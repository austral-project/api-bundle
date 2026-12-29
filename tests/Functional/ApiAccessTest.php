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

use Austral\ApiBundle\Controller\ApiController;
use Austral\ApiBundle\Http\ApiResponder;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Security\ApiTokenResolver;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The access of the API by default (austral_api.access: token): nothing without a token, not even its description or the
 * name of its resources; the right of preview of a token.
 */
#[CoversClass(ApiTokenResolver::class)]
#[CoversClass(ApiController::class)]
#[CoversClass(ApiResponder::class)]
#[CoversClass(OpenApiBuilder::class)]
final class ApiAccessTest extends ApiTestCase
{
  /**
   * {@inheritDoc}
   */
  public static function apiConfig(): array
  {
    return ['cors' => ['origins' => ['https://www.austral.test']], 'cache' => ['max_age' => 60, 'shared_max_age' => 600]];
  }

  public function testNothingIsGivenWithoutToken(): void
  {
    foreach (['/api/v1/openapi.json', '/api/v1/articles', '/api/v1/articles/1', '/api/v1/unknown', '/api/v1/unknown/1'] as $url)
    {
      $this->client->request('GET', $url);

      self::assertResponseStatusCodeSame(401, $url);
      self::assertSame(['status' => 401, 'error' => 'unauthorized'], $this->json(), 'An unknown resource is not told apart.');
      self::assertResponseHeaderSame('WWW-Authenticate', 'Bearer');
      self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    $this->client->request('OPTIONS', '/api/v1/articles', server: ['HTTP_ORIGIN' => 'https://www.austral.test', 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET']);

    self::assertResponseStatusCodeSame(204, 'The preflight has no token.');
  }

  public function testATokenWithoutPreviewReadsThePublishedContent(): void
  {
    $server = ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token(preview: false)->token];

    $this->client->request('GET', '/api/v1/articles', server: $server);

    self::assertResponseIsSuccessful();
    self::assertSame(['1'], array_column($this->json()['data'], 'id'), 'Without the drafts.');
    self::assertSame('max-age=60, private', $this->client->getResponse()->headers->get('Cache-Control'), 'Never in a shared cache.');

    $this->client->request('GET', '/api/v1/articles/2', server: $server);

    self::assertResponseStatusCodeSame(404, 'A draft.');

    $this->client->request('GET', '/api/v1/openapi.json', server: $server);

    self::assertResponseIsSuccessful();
    self::assertSame([['apiToken' => []]], $this->json()['paths']['/articles']['get']['security'], 'The token is required.');
    self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
  }

  public function testATokenWithPreviewReadsTheDrafts(): void
  {
    $this->client->request('GET', '/api/v1/articles', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token()->token]);

    self::assertSame(['1', '2'], array_column($this->json()['data'], 'id'));
    self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
  }
}
