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

namespace Austral\ApiBundle\Tests\Functional;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Context\ApiContextFactory;
use Austral\ApiBundle\Controller\ApiController;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\Http\ApiPath;
use Austral\ApiBundle\Http\ApiResponder;
use Austral\ApiBundle\Http\CorsPolicy;
use Austral\ApiBundle\Listener\ApiHttpListener;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceRegistry;
use Austral\ApiBundle\Security\ApiTokenIssuer;
use Austral\ApiBundle\Security\PreviewTokenResolver;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The API through HTTP: the OpenAPI description, a resource of the application (its collection, an element), the
 * errors in JSON, the ETag and the 304, the cache, CORS (the preflight, the errors), the preview tokens (401, drafts,
 * private responses) and the context (format json under the path, language, domain).
 */
#[CoversClass(ApiController::class)]
#[CoversClass(ApiContextFactory::class)]
#[CoversClass(ApiContext::class)]
#[CoversClass(ApiResponder::class)]
#[CoversClass(ApiHttpListener::class)]
#[CoversClass(ApiPath::class)]
#[CoversClass(CorsPolicy::class)]
#[CoversClass(ApiNormalizer::class)]
#[CoversClass(ApiResourceRegistry::class)]
#[CoversClass(OpenApiBuilder::class)]
#[CoversClass(PreviewTokenResolver::class)]
#[CoversClass(ApiTokenIssuer::class)]
final class ApiTest extends ApiTestCase
{
  public function testTheOpenApiDescription(): void
  {
    $this->client->request('GET', '/api/v1/openapi.json');

    self::assertResponseIsSuccessful();
    self::assertResponseHeaderSame('Content-Type', 'application/json');
    $openapi = $this->json();
    self::assertSame('3.1.0', $openapi['openapi']);
    self::assertSame([['url' => '/api/v1']], $openapi['servers']);
    self::assertSame(['/articles', '/articles/{id}', '/context'], array_keys($openapi['paths']), 'The context has no element.');
    $collection = $openapi['paths']['/articles']['get'];
    self::assertSame(['language', 'domain', 'search'], array_column($collection['parameters'], 'name'));
    self::assertSame(['200', '304', '401', '404', '503'], array_map(strval(...), array_keys($collection['responses'])));
    self::assertSame('#/components/schemas/ArticlesCollection', $collection['responses']['200']['content']['application/json']['schema']['properties']['data']['$ref']);
    self::assertSame([[], ['previewToken' => []]], $collection['security'], 'The preview token is optional.');
    self::assertSame(['id', 'language', 'domain'], array_column($openapi['paths']['/articles/{id}']['get']['parameters'], 'name'));
    self::assertSame(['Error', 'ArticlesCollection', 'Articles', 'ContextCollection'], array_keys($openapi['components']['schemas']));
    self::assertSame(['type' => 'http', 'scheme' => 'bearer'], array_intersect_key($openapi['components']['securitySchemes']['previewToken'], ['type' => true, 'scheme' => true]));
  }

  public function testACollectionAndAnElement(): void
  {
    $this->client->request('GET', '/api/v1/articles');

    self::assertResponseIsSuccessful();
    self::assertSame(['data' => [['id' => '1', 'title' => 'Austral', 'titleLength' => 7]]], $this->json(), 'The published articles, completed by the extension of the application.');
    $response = $this->client->getResponse();
    self::assertSame('max-age=60, public, s-maxage=600', $response->headers->get('Cache-Control'));
    self::assertSame(['Origin', 'Authorization'], $response->getVary());
    self::assertNotNull($response->getEtag());

    $this->client->request('GET', '/api/v1/articles/1');

    self::assertResponseIsSuccessful();
    self::assertSame(['data' => ['id' => '1', 'title' => 'Austral', 'titleLength' => 7]], $this->json());
  }

  public function testTheErrorsAreInJson(): void
  {
    foreach ([
      ['GET', '/api/v1/articles/2', 404, 'not_found'],         // a draft, without preview token
      ['GET', '/api/v1/articles/3', 404, 'not_found'],         // unknown
      ['GET', '/api/v1/unknown', 404, 'not_found'],            // unknown resource
      ['GET', '/api/v1/context/1', 404, 'not_found'],          // a resource without element
      ['GET', '/api/v2/articles', 404, 'not_found'],           // no route under the path of the API
      ['POST', '/api/v1/articles', 405, 'method_not_allowed'], // read only
    ] as [$method, $url, $status, $error])
    {
      $this->client->request($method, $url);

      self::assertResponseStatusCodeSame($status, "{$method} {$url}");
      self::assertResponseHeaderSame('Content-Type', 'application/json');
      self::assertSame(['status' => $status, 'error' => $error], $this->json(), "{$method} {$url}: never a trace nor a message.");
      self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }
    self::assertStringContainsString('GET', (string) $this->client->getResponse()->headers->get('Allow'), 'The header of the error is kept.');
  }

  public function testTheEtagAnswers304(): void
  {
    $this->client->request('GET', '/api/v1/articles');
    $etag = (string) $this->client->getResponse()->getEtag();

    $this->client->request('GET', '/api/v1/articles', server: ['HTTP_IF_NONE_MATCH' => $etag]);

    self::assertResponseStatusCodeSame(304);
    self::assertSame('', $this->client->getResponse()->getContent());

    $this->client->request('GET', '/api/v1/articles', server: ['HTTP_IF_NONE_MATCH' => '"other"']);

    self::assertResponseStatusCodeSame(200);
  }

  public function testThePreflightOfCors(): void
  {
    $this->client->request('OPTIONS', '/api/v1/articles', server: ['HTTP_ORIGIN' => 'https://www.austral.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);

    self::assertResponseStatusCodeSame(204);
    self::assertResponseHeaderSame('Access-Control-Allow-Origin', 'https://www.austral.test');
    self::assertResponseHeaderSame('Access-Control-Allow-Methods', 'GET, OPTIONS');
    self::assertResponseHeaderSame('Access-Control-Allow-Headers', 'Authorization, Content-Type, If-None-Match');
    self::assertResponseHeaderSame('Access-Control-Max-Age', '600');

    $this->client->request('OPTIONS', '/api/v1/articles', server: ['HTTP_ORIGIN' => 'https://www.austral-docs.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);

    self::assertResponseStatusCodeSame(204);
    self::assertResponseNotHasHeader('Access-Control-Allow-Origin', 'An origin that is not allowed.');
    self::assertResponseNotHasHeader('Access-Control-Allow-Methods');
  }

  public function testTheHeadersOfCorsOnTheDataAndTheErrors(): void
  {
    foreach (['/api/v1/articles' => 200, '/api/v1/unknown' => 404] as $url => $status)
    {
      $this->client->request('GET', $url, server: ['HTTP_ORIGIN' => 'https://www.austral.test']);

      self::assertResponseStatusCodeSame($status);
      self::assertResponseHeaderSame('Access-Control-Allow-Origin', 'https://www.austral.test');
      self::assertContains('Origin', $this->client->getResponse()->getVary());
      self::assertResponseNotHasHeader('Access-Control-Allow-Methods', 'Not a preflight.');
    }
  }

  public function testAnInvalidTokenIsRefused(): void
  {
    $revoked = $this->token('Revoked');
    $this->service(ApiTokenIssuer::class)->revoke($revoked->entity);
    $expired = $this->token('Expired', 1);
    $this->clock()->setNow('2026-06-03T10:00:00+00:00');

    foreach (['Bearer wrong', 'Bearer austral_api_'.str_repeat('0', 64), 'Basic dXNlcg==', 'Bearer '.$revoked->token, 'Bearer '.$expired->token] as $header)
    {
      $this->client->request('GET', '/api/v1/articles', server: ['HTTP_AUTHORIZATION' => $header]);

      self::assertResponseStatusCodeSame(401, $header);
      self::assertSame(['status' => 401, 'error' => 'unauthorized'], $this->json());
      self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer');
    }
  }

  public function testAPreviewTokenShowsTheDrafts(): void
  {
    $issued = $this->token();

    $this->client->request('GET', '/api/v1/articles/2', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$issued->token]);

    self::assertResponseIsSuccessful();
    self::assertSame(['data' => ['id' => '2', 'title' => 'Storybook', 'titleLength' => 9]], $this->json());
    $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
    self::assertStringContainsString('private', $cacheControl);
    self::assertStringContainsString('no-store', $cacheControl);

    $this->client->request('GET', '/api/v1/articles', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$issued->token]);

    self::assertSame(['1', '2'], array_column($this->json()['data'], 'id'));
    $this->doctrine()->clear();
    $token = $this->doctrine()->find(ApiTokenInterface::class, $issued->entity->getId());
    self::assertInstanceOf(ApiTokenInterface::class, $token);
    self::assertSame('2026-06-01 10:00', $token->getLastUsedAt()?->format('Y-m-d H:i'), 'The last use is saved.');
  }

  public function testTheContextOfTheRequest(): void
  {
    $this->client->request('GET', '/api/v1/context');

    self::assertSame(['data' => ['format' => 'json', 'language' => 'en', 'domain' => null, 'preview' => false]], $this->json(), 'The format of a request under the path of the API is json.');

    $this->client->request('GET', '/api/v1/context', ['language' => 'fr', 'domain' => ' austral-docs ']);

    self::assertSame(['data' => ['format' => 'json', 'language' => 'fr', 'domain' => 'austral-docs', 'preview' => false]], $this->json());

    $this->client->request('GET', '/api/v1/context', ['language' => ['fr'], 'domain' => '']);

    self::assertSame(['data' => ['format' => 'json', 'language' => 'en', 'domain' => null, 'preview' => false]], $this->json(), 'A parameter that is not a string or is empty is ignored.');
  }
}
