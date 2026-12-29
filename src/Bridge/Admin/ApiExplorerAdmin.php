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

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\ApiBundle\Http\ApiResponder;
use Austral\ApiBundle\Security\ApiTokenResolver;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Api Explorer Admin.
 *
 * Page module api/explorer of admin-bundle: the paths of the API, their parameters, the fields of their data, and a
 * try (ApiExplorer), without token: the roles of the module are the access.
 * - index: the page of a path (?entry=), its parameters (?p[...]=), the answer of the last try (once);
 * - call: a try on the published content (POST, CSRF token of the admin);
 * - preview: a try with the content not published yet (POST, CSRF token of the admin), its own role;
 * - description: the OpenAPI description in a file, the one of the API needs a token.
 *
 * A try applies its domain and its language to the services of the site: the answer is kept in the session and the
 * page is shown by another request (303), once and not stored (NoStoreListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiExplorerAdmin extends Admin
{
  /**
   * Template of the page.
   */
  public const string TEMPLATE = '@AustralApi/admin/explorer.html.twig';

  /**
   * Key of the session of the answer of the last try.
   */
  public const string SESSION_RESULT = 'austral_api.explorer.result';

  /**
   * Name of the file of the OpenAPI description.
   */
  public const string FILENAME = 'openapi.json';

  /**
   * Characters of a parameter, at most.
   */
  public const int PARAMETER_MAX_LENGTH = 500;

  /**
   * ApiExplorerAdmin constructor
   *
   * @param ApiExplorer       $explorer
   * @param CsrfGuard         $csrf
   * @param AdminUrlGenerator $urls
   * @param string            $access   austral_api.access (ApiTokenResolver::ACCESS_*)
   */
  public function __construct(
    private readonly ApiExplorer $explorer,
    private readonly CsrfGuard $csrf,
    private readonly AdminUrlGenerator $urls,
    private readonly string $access,
  ) {
  }

  /**
   * index
   * The page of a path of the API, the first one by default.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function index(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    $entries = $this->explorer->entries();
    $entry = $entries[$request->query->getString('entry')] ?? (reset($entries) ?: null);
    $values = null !== $entry ? $this->values($request->query->all()['p'] ?? null, $entry) : [];
    $url = null !== $entry ? $this->explorer->url($request, $entry, $values) : '';
    $event->setTemplate(self::TEMPLATE)->addVars(['austral_api_explorer' => [
      'entries' => $entries,
      'entry' => $entry,
      'parameters' => null !== $entry ? $this->explorer->parameters($entry) : [],
      'fields' => null !== $entry ? $this->explorer->fields($entry) : [],
      'domains' => $this->explorer->domains($request),
      'values' => $values,
      'url' => $url,
      'curl' => "curl '{$url}'".(ApiTokenResolver::ACCESS_PUBLIC !== $this->access ? " -H 'Authorization: Bearer <token>'" : ''),
      'result' => $this->result($request, $url),
      'can_call' => $event->getModule()->isGranted('call'),
      'can_preview' => $event->getModule()->isGranted('preview'),
      'can_download' => $event->getModule()->isGranted('description'),
    ]]);
  }

  /**
   * call
   * A try on the published content.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException without a valid CSRF token
   * @throws NotFoundHttpException     when the path is unknown
   */
  public function call(PageAdminEvent $event): void
  {
    $this->tryEntry($event, false);
  }

  /**
   * preview
   * A try with the content not published yet.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException without a valid CSRF token
   * @throws NotFoundHttpException     when the path is unknown
   */
  public function preview(PageAdminEvent $event): void
  {
    $this->tryEntry($event, true);
  }

  /**
   * description
   * The OpenAPI description of the API, in a file.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function description(PageAdminEvent $event): void
  {
    $response = new JsonResponse($this->explorer->description($event->getRequest()));
    $response->setEncodingOptions(ApiResponder::JSON_FLAGS | \JSON_PRETTY_PRINT);
    $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, self::FILENAME));
    $event->setResponse($response);
  }

  /**
   * tryEntry
   * Calls the API with the values of the form, then shows the page with its answer.
   *
   * @param PageAdminEvent $event
   * @param bool           $preview
   *
   * @return void
   *
   * @throws AccessDeniedHttpException without a valid CSRF token
   * @throws NotFoundHttpException     when the path is unknown
   */
  private function tryEntry(PageAdminEvent $event, bool $preview): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      $event->setResponse(new RedirectResponse($this->urls->module($event->getModule()), Response::HTTP_SEE_OTHER));

      return;
    }
    $this->csrf->check($request);
    $entry = $this->explorer->entries()[$request->request->getString('entry')] ?? throw new NotFoundHttpException('No path of the API with this name.');
    $values = $this->values($request->request->all()['p'] ?? null, $entry);
    $request->getSession()->set(self::SESSION_RESULT, [
      'url' => $this->explorer->url($request, $entry, $values),
      'preview' => $preview,
    ] + $this->explorer->call($request, $entry, $values, $preview));
    $event->setResponse(new RedirectResponse($this->urls->module($event->getModule(), parameters: ['entry' => $entry['path'], 'p' => $values]), Response::HTTP_SEE_OTHER));
  }

  /**
   * result
   * The answer of the last try when it is the one of this URL, removed from the session; the page is then not stored.
   *
   * @param Request $request
   * @param string  $url
   *
   * @return array<string, mixed>|null
   */
  private function result(Request $request, string $url): ?array
  {
    if (!$request->hasSession() || !$request->getSession()->has(self::SESSION_RESULT))
    {
      return null;
    }
    $result = $request->getSession()->remove(self::SESSION_RESULT);
    $request->attributes->set(ApiTokenAdmin::ATTRIBUTE_NO_STORE, true);

    return \is_array($result) && $url === ($result['url'] ?? null) ? $result : null;
  }

  /**
   * values
   * The values of the parameters of a path, the unknown and the empty ones ignored.
   *
   * @param mixed                                                                          $values
   * @param array{path: string, resource: string, item: bool, label: string, help: string} $entry
   *
   * @return array<string, string>
   */
  private function values(mixed $values, array $entry): array
  {
    $known = [];
    foreach (array_keys($this->explorer->parameters($entry)) as $name)
    {
      $value = \is_array($values) && \is_string($values[$name] ?? null) ? trim($values[$name]) : '';
      if ('' !== $value)
      {
        $known[$name] = mb_substr($value, 0, self::PARAMETER_MAX_LENGTH);
      }
    }

    return $known;
  }
}
