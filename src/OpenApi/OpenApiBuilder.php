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

namespace Austral\ApiBundle\OpenApi;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\ApiBundle\Resource\ApiResourceRegistry;
use Austral\ApiBundle\Security\ApiTokenResolver;

/**
 * Austral Open Api Builder.
 *
 * The OpenAPI 3.1 description of the API (GET <path>/v1/openapi.json), built from the resources: for each resource
 * its collection (GET /<name>) and its element (GET /<name>/{id}) when it has them, with the common parameters
 * language and domain and the parameters of its collection; the schemas of the resources in components.schemas
 * (<Name>, <Name>Collection), the data under "data"; the token as a bearer security, optional with a public access; the responses
 * 200, 304, 401, 404 and 503.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class OpenApiBuilder
{
  /**
   * Version of OpenAPI.
   */
  public const string OPENAPI_VERSION = '3.1.0';

  /**
   * Title of the API.
   */
  public const string TITLE = 'Austral API';

  /**
   * Version of the API.
   */
  public const string VERSION = '1.0.0';

  /**
   * Name of the security scheme of the token.
   */
  public const string SECURITY_SCHEME = 'apiToken';

  /**
   * OpenApiBuilder constructor
   *
   * @param ApiResourceRegistry $resources
   * @param string              $access    austral_api.access (ApiTokenResolver::ACCESS_*)
   */
  public function __construct(
    private ApiResourceRegistry $resources,
    private string $access = ApiTokenResolver::ACCESS_TOKEN,
  ) {
  }

  /**
   * build
   *
   * @param string $serverUrl URL of the routes of the version (/api/v1)
   *
   * @return array<string, mixed>
   *
   * @throws \LogicException when two resources have the same name or a name is not valid
   */
  public function build(string $serverUrl): array
  {
    $paths = [];
    $schemas = [
      'Error' => [
        'type' => 'object',
        'properties' => [
          'status' => ['type' => 'integer', 'example' => 404],
          'error' => ['type' => 'string', 'example' => 'not_found'],
        ],
        'required' => ['status', 'error'],
      ],
    ];
    foreach ($this->resources->all() as $name => $resource)
    {
      $schemaName = self::schemaName($name);
      $collectionSchema = $resource->getCollectionSchema();
      if (null !== $collectionSchema)
      {
        $schemas[self::collectionSchemaName($name)] = $collectionSchema;
        $paths['/'.$name] = ['get' => $this->operation($resource, 'collection', self::collectionSchemaName($name), [...self::commonParameters(), ...$resource->getCollectionParameters()])];
      }
      $itemSchema = $resource->getItemSchema();
      if (null !== $itemSchema)
      {
        $schemas[$schemaName] = $itemSchema;
        $paths['/'.$name.'/{id}'] = ['get' => $this->operation($resource, 'item', $schemaName, [
          ['name' => 'id', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']],
          ...self::commonParameters(),
        ])];
      }
    }

    return [
      'openapi' => self::OPENAPI_VERSION,
      'info' => ['title' => self::TITLE, 'version' => self::VERSION],
      'servers' => [['url' => $serverUrl]],
      'paths' => [] === $paths ? new \ArrayObject() : $paths,
      'components' => [
        'schemas' => $schemas,
        'securitySchemes' => [
          self::SECURITY_SCHEME => [
            'type' => 'http',
            'scheme' => 'bearer',
            'description' => 'Token of the API; with the right of preview, the content not published yet is shown (drafts).',
          ],
        ],
        'responses' => [
          'NotModified' => ['description' => 'Not modified: the ETag sent in If-None-Match is the one of the data.'],
          'Unauthorized' => ['description' => 'The token is missing, not valid, revoked or expired.', 'content' => self::errorContent()],
          'NotFound' => ['description' => 'Not found.', 'content' => self::errorContent()],
          'ServiceUnavailable' => ['description' => 'The site is in maintenance.', 'content' => self::errorContent()],
        ],
      ],
    ];
  }

  /**
   * schemaName
   * The name of the schema of a resource: its name in Pascal case (pages: Pages, social-networks: SocialNetworks).
   *
   * @param string $name
   *
   * @return string
   */
  public static function schemaName(string $name): string
  {
    return str_replace(' ', '', ucwords((string) preg_replace('/[^a-z0-9]+/', ' ', $name)));
  }

  /**
   * collectionSchemaName
   * The name of the schema of the collection of a resource: <Name>Collection.
   *
   * @param string $name Name of the resource
   *
   * @return string
   */
  public static function collectionSchemaName(string $name): string
  {
    return self::schemaName($name).'Collection';
  }

  /**
   * itemReference
   * The reference of the schema of an element of a resource, for the schema of its collection.
   *
   * @param string $name Name of the resource
   *
   * @return array{'$ref': string}
   */
  public static function itemReference(string $name): array
  {
    return ['$ref' => '#/components/schemas/'.self::schemaName($name)];
  }

  /**
   * commonParameters
   * The parameters of every route of a resource.
   *
   * @return list<array<string, mixed>>
   */
  public static function commonParameters(): array
  {
    return [
      ['name' => ApiContext::PARAMETER_LANGUAGE, 'in' => 'query', 'required' => false, 'description' => 'Language of the content (fr, en...), the language of the request by default.', 'schema' => ['type' => 'string']],
      ['name' => ApiContext::PARAMETER_DOMAIN, 'in' => 'query', 'required' => false, 'description' => 'Domain of the content (its key or its id), on a site with several domains.', 'schema' => ['type' => 'string']],
    ];
  }

  /**
   * errorContent
   *
   * @return array<string, mixed>
   */
  public static function errorContent(): array
  {
    return ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]];
  }

  /**
   * operation
   *
   * @param ApiResourceInterface       $resource
   * @param string                     $kind       collection or item
   * @param string                     $schemaName
   * @param list<array<string, mixed>> $parameters
   *
   * @return array<string, mixed>
   */
  private function operation(ApiResourceInterface $resource, string $kind, string $schemaName, array $parameters): array
  {
    return [
      'operationId' => lcfirst(self::schemaName($resource->getName())).ucfirst($kind),
      'summary' => $resource->getDescription(),
      'tags' => [$resource->getName()],
      'parameters' => $parameters,
      'security' => ApiTokenResolver::ACCESS_PUBLIC === $this->access ? [new \ArrayObject(), [self::SECURITY_SCHEME => []]] : [[self::SECURITY_SCHEME => []]],
      'responses' => [
        '200' => [
          'description' => 'The data.',
          'headers' => ['ETag' => ['schema' => ['type' => 'string']]],
          'content' => ['application/json' => ['schema' => [
            'type' => 'object',
            'properties' => ['data' => ['$ref' => '#/components/schemas/'.$schemaName]],
            'required' => ['data'],
          ]]],
        ],
        '304' => ['$ref' => '#/components/responses/NotModified'],
        '401' => ['$ref' => '#/components/responses/Unauthorized'],
        '404' => ['$ref' => '#/components/responses/NotFound'],
        '503' => ['$ref' => '#/components/responses/ServiceUnavailable'],
      ],
    ];
  }
}
