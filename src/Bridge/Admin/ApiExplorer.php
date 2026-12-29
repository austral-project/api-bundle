<?php

/*
 * This file is part of the Austral Api Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\ApiBundle\Bridge\Admin;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Context\ApiContextFactory;
use Austral\ApiBundle\Http\ApiPath;
use Austral\ApiBundle\Http\ApiResponder;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Austral Api Explorer.
 *
 * What the page "Explore the API" of the admin shows, read from the OpenAPI description (OpenApiBuilder), so a resource
 * of the application is in it without anything to declare:
 * - entries(): the paths of the API, with their label and their help;
 * - entry(): the parameters of a path and the fields of its data;
 * - call(): the answer of the API to a request of the page. No token: the module checks the access (its roles), and
 *   ApiExplorerScope the sites and the languages of the user (404 for the others).
 *
 * The labels are translated (domain austral, keys api.resources.<name>...); a resource without translation has its name
 * and its description (ApiResourceInterface::getDescription()).
 *
 * call() applies the domain and the language asked for to the services of the site: nothing else is rendered by the
 * same request (ApiExplorerAdmin redirects after it).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiExplorer
{
  /**
   * Bytes of an answer shown in the page, at most.
   */
  public const int MAX_LENGTH = 200000;

  /**
   * Parameter of the id of an element.
   */
  public const string PARAMETER_ID = 'id';

  /**
   * End of the path of an element.
   */
  public const string ITEM_SUFFIX = '/{'.self::PARAMETER_ID.'}';

  /**
   * ApiExplorer constructor
   *
   * @param OpenApiBuilder       $openApiBuilder
   * @param ApiResourceRegistry  $resources
   * @param ApiContextFactory    $contextFactory
   * @param ApiPath              $path
   * @param TranslatorInterface  $translator
   * @param ApiExplorerScope     $scope
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private OpenApiBuilder $openApiBuilder,
    private ApiResourceRegistry $resources,
    private ApiContextFactory $contextFactory,
    private ApiPath $path,
    private TranslatorInterface $translator,
    private ApiExplorerScope $scope,
    private ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * description
   * The OpenAPI description, as given by the API.
   *
   * @param Request $request Request of the admin
   *
   * @return array<string, mixed>
   */
  public function description(Request $request): array
  {
    return $this->openApiBuilder->build($request->getBasePath().$this->path->getVersionPath());
  }

  /**
   * entries
   * The paths of the API: a collection or an element of a resource.
   *
   * @return array<string, array{path: string, resource: string, item: bool, label: string, help: string}>
   */
  public function entries(): array
  {
    $entries = [];
    foreach ($this->resources->all() as $name => $resource)
    {
      $help = $resource->getDescription();
      if (null !== $resource->getCollectionSchema())
      {
        $entries["/{$name}"] = [
          'path' => "/{$name}",
          'resource' => $name,
          'item' => false,
          'label' => $this->translate("api.resources.{$name}.collection", ucfirst($name)),
          'help' => $this->translate("api.resources.{$name}.collection_help", $help),
        ];
      }
      if (null !== $resource->getItemSchema())
      {
        $entries["/{$name}".self::ITEM_SUFFIX] = [
          'path' => "/{$name}".self::ITEM_SUFFIX,
          'resource' => $name,
          'item' => true,
          'label' => $this->translate("api.resources.{$name}.item", $this->translator->trans('api.explorer.item', ['%name%' => ucfirst($name)], 'austral')),
          'help' => $this->translate("api.resources.{$name}.item_help", $help),
        ];
      }
    }

    return $entries;
  }

  /**
   * parameters
   * The parameters of a path: the id or the parameters of the resource first, then the common ones (language, domain).
   *
   * @param array{path: string, resource: string, item: bool, label: string, help: string} $entry
   *
   * @return array<string, array{name: string, label: string, help: string, required: bool}>
   */
  public function parameters(array $entry): array
  {
    $parameters = $entry['item'] ? [['name' => self::PARAMETER_ID, 'required' => true]] : ($this->resources->get($entry['resource'])?->getCollectionParameters() ?? []);
    $described = [];
    foreach ([...$parameters, ['name' => ApiContext::PARAMETER_LANGUAGE], ['name' => ApiContext::PARAMETER_DOMAIN]] as $parameter)
    {
      $name = \is_string($parameter['name'] ?? null) ? $parameter['name'] : '';
      if ('' === $name || isset($described[$name]))
      {
        continue;
      }
      $help = \is_string($parameter['description'] ?? null) ? $parameter['description'] : '';
      $described[$name] = [
        'name' => $name,
        'label' => $this->translate("api.resources.{$entry['resource']}.parameters.{$name}", $this->translate("api.explorer.parameters.{$name}", $name)),
        'help' => $this->translate("api.resources.{$entry['resource']}.parameters_help.{$name}", $this->translate("api.explorer.parameters_help.{$name}", $help)),
        'required' => true === ($parameter['required'] ?? false),
      ];
    }

    return $described;
  }

  /**
   * fields
   * The fields of the data of a path: of the element, or of each element of a list.
   *
   * @param array{path: string, resource: string, item: bool, label: string, help: string} $entry
   *
   * @return list<array{label: string, description: string|null, value: string}>
   */
  public function fields(array $entry): array
  {
    $resource = $this->resources->get($entry['resource']);
    // The full element describes the list better than its short form, when the resource has one
    $schema = $resource?->getItemSchema() ?? $resource?->getCollectionSchema() ?? [];
    $schema = match (true)
    {
      \is_array($schema['items'] ?? null) => $schema['items'],
      \is_array($schema['additionalProperties'] ?? null) => $schema['additionalProperties'],
      default => $schema,
    };
    $fields = [];
    foreach (\is_array($schema['properties'] ?? null) ? $schema['properties'] : [] as $name => $field)
    {
      $field = \is_array($field) ? $field : [];
      $description = match (true)
      {
        \is_string($field['description'] ?? null) => $field['description'],
        \is_scalar($field['example'] ?? null) => $this->translator->trans('api.explorer.example', ['%value%' => (string) $field['example']], 'austral'),
        default => '',
      };
      $description = $this->translate("api.resources.{$entry['resource']}.fields.{$name}", $description);
      $types = array_filter((array) ($field['type'] ?? 'object'), is_string(...));
      $fields[] = ['label' => (string) $name, 'description' => '' !== $description ? $description : null, 'value' => implode(' | ', $types)];
    }

    return $fields;
  }

  /**
   * domains
   * The domains of the user to choose (the resource "domains" of the bridge domain-bundle), empty without this
   * resource.
   *
   * @param Request $request Request of the admin
   *
   * @return array<string, string> Key or id of a domain => its name
   */
  public function domains(Request $request): array
  {
    $domains = $this->resources->get('domains')?->collection(ApiContext::fromRequest($request));
    $choices = [];
    foreach (\is_array($domains) ? $domains : [] as $domain)
    {
      $key = \is_array($domain) ? ($domain['keyname'] ?? null) ?: ($domain['id'] ?? null) : null;
      if (\is_string($key) && \is_string($domain['id'] ?? null) && $this->scope->isDomainAllowed($domain['id']))
      {
        $choices[$key] = \is_string($domain['name'] ?? null) ? $domain['name'] : $key;
      }
    }

    return $choices;
  }

  /**
   * url
   * The URL of the API for these parameters, an id not given stays {id}.
   *
   * @param Request                                                                        $request    Request of the admin
   * @param array{path: string, resource: string, item: bool, label: string, help: string} $entry
   * @param array<string, string>                                                          $parameters
   *
   * @return string Absolute URL
   */
  public function url(Request $request, array $entry, array $parameters): string
  {
    $path = $entry['path'];
    if ($entry['item'])
    {
      if (isset($parameters[self::PARAMETER_ID]))
      {
        $path = str_replace('{'.self::PARAMETER_ID.'}', rawurlencode($parameters[self::PARAMETER_ID]), $path);
      }
      unset($parameters[self::PARAMETER_ID]);
    }
    // A "/" is valid in a query: a path stays readable
    $query = str_replace('%2F', '/', http_build_query($parameters, '', '&', \PHP_QUERY_RFC3986));

    return $request->getSchemeAndHttpHost().$request->getBasePath().$this->path->getVersionPath().$path.('' !== $query ? "?{$query}" : '');
  }

  /**
   * call
   * The answer of the API: the data or the error, as the API gives them. An exception that is not an HTTP exception is
   * logged and answers 500, without its message.
   *
   * @param Request                                                                        $request    Request of the admin
   * @param array{path: string, resource: string, item: bool, label: string, help: string} $entry
   * @param array<string, string>                                                          $parameters
   * @param bool                                                                           $preview    With the content not published yet
   *
   * @return array{status: int, body: string, truncated: bool, duration: int, size: int}
   */
  public function call(Request $request, array $entry, array $parameters, bool $preview): array
  {
    $start = hrtime(true);
    $status = Response::HTTP_OK;
    try
    {
      $apiRequest = Request::create($this->url($request, $entry, $parameters));
      $apiRequest->setLocale($request->getDefaultLocale());
      $this->scope->prepare();
      $context = $this->contextFactory->initialize(ApiContext::fromRequest($apiRequest, null, $preview));
      if (!$this->scope->isAllowed($context))
      {
        throw new NotFoundHttpException('Not a site or a language of the user.');
      }
      $resource = $this->resources->get($entry['resource']);
      $data = $entry['item'] ? $resource?->item($context, $parameters[self::PARAMETER_ID] ?? '') : $resource?->collection($context);
      if (null === $data)
      {
        $status = Response::HTTP_NOT_FOUND;
      }
      $json = json_encode(['data' => $data], ApiResponder::JSON_FLAGS);
      $body = json_encode(['data' => $data], ApiResponder::JSON_FLAGS | \JSON_PRETTY_PRINT);
    }
    catch (HttpExceptionInterface $exception)
    {
      $status = $exception->getStatusCode();
    }
    catch (\Throwable $exception)
    {
      $status = Response::HTTP_INTERNAL_SERVER_ERROR;
      $this->logger?->error('The explorer of the API cannot read {path}: {message}', ['path' => $entry['path'], 'message' => $exception->getMessage(), 'exception' => $exception]);
    }
    if (Response::HTTP_OK !== $status || !isset($json, $body))
    {
      $error = ['status' => $status, 'error' => ApiResponder::errorCode($status)];
      $json = json_encode($error, ApiResponder::JSON_FLAGS);
      $body = json_encode($error, ApiResponder::JSON_FLAGS | \JSON_PRETTY_PRINT);
    }

    return [
      'status' => $status,
      'body' => mb_strcut($body, 0, self::MAX_LENGTH, 'UTF-8'),
      'truncated' => \strlen($body) > self::MAX_LENGTH,
      'duration' => (int) round((hrtime(true) - $start) / 1_000_000),
      'size' => \strlen($json),
    ];
  }

  /**
   * translate
   * A translation of the domain austral, the default text when the key has none.
   *
   * @param string $key
   * @param string $default
   *
   * @return string
   */
  private function translate(string $key, string $default): string
  {
    $translation = $this->translator->trans($key, [], 'austral');

    return $key !== $translation ? $translation : $default;
  }
}
