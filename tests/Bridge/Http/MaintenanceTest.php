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

namespace Austral\ApiBundle\Tests\Bridge\Http;

use Austral\ApiBundle\Listener\ApiHttpListener;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The maintenance of http-bundle under the path of the API: the format of the request is json before its listener,
 * the answer is the 503 in JSON, with the headers of CORS.
 */
#[CoversClass(ApiHttpListener::class)]
final class MaintenanceTest extends ApiTestCase
{
  /**
   * {@inheritDoc}
   */
  public static function withAdmin(): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public static function withMaintenance(): bool
  {
    return true;
  }

  public function testTheMaintenanceAnswersInJson(): void
  {
    $this->client->request('GET', '/api/v1/articles', server: ['HTTP_ORIGIN' => 'https://www.austral.test']);

    self::assertResponseStatusCodeSame(503);
    self::assertResponseHeaderSame('Content-Type', 'application/json');
    self::assertSame(['status' => 503, 'error' => 'maintenance', 'retryAfter' => 3600], $this->json());
    self::assertResponseHeaderSame('Access-Control-Allow-Origin', 'https://www.austral.test');
  }
}
