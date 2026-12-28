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

namespace Austral\ApiBundle\Tests\Webhook;

use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Austral\ApiBundle\Webhook\Message\WebhookMessage;
use Austral\ApiBundle\Webhook\Message\WebhookMessageHandler;
use Austral\ApiBundle\Webhook\WebhookDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The webhooks with Messenger: a message by target after the flush (synchronous here: no transport), handled by the
 * WebhookMessageHandler; the key of the signature is not in the message; a call that fails never breaks the save.
 */
#[CoversClass(WebhookMessage::class)]
#[CoversClass(WebhookMessageHandler::class)]
#[CoversClass(WebhookDispatcher::class)]
final class MessengerWebhookTest extends ApiTestCase
{
  /**
   * @var list<string>
   */
  private array $bodies = [];

  /**
   * @var int
   */
  private int $status = 200;

  /**
   * {@inheritDoc}
   */
  public static function apiConfig(): array
  {
    return ['webhook' => ['url' => 'https://www.austral.test/api/revalidate', 'secret' => 'the-secret']];
  }

  /**
   * {@inheritDoc}
   */
  public static function withMessenger(): bool
  {
    return true;
  }

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    $client = static::getContainer()->get('http_client');
    self::assertInstanceOf(MockHttpClient::class, $client);
    $client->setResponseFactory(function (string $method, string $url, array $options): MockResponse {
      $this->bodies[] = (string) ($options['body'] ?? '');

      return new MockResponse('', ['http_code' => $this->status]);
    });
  }

  public function testTheMessagesAreSentAfterTheFlush(): void
  {
    $this->doctrine()->persist(new Article('3', 'Demo'));
    $this->doctrine()->flush();

    self::assertCount(1, $this->bodies, 'Handled by Messenger after the flush.');
    self::assertSame('created', json_decode($this->bodies[0], true)['event'] ?? null);
    self::assertStringNotContainsString('the-secret', serialize(new WebhookMessage(['event' => 'created'], 'https://www.austral.test/api/revalidate')));
  }

  public function testAMessageThatFailsNeverBreaksTheSave(): void
  {
    $this->status = 503;
    $this->doctrine()->persist(new Article('4', 'Demo'));
    $this->doctrine()->flush();

    self::assertCount(1, $this->bodies);
    self::assertNotNull($this->doctrine()->find(Article::class, '4'));
  }

  public function testAUrlNoLongerCalledIsDropped(): void
  {
    $this->service(WebhookMessageHandler::class)->__invoke(new WebhookMessage(['event' => 'created', 'domain' => null], 'https://www.austral.test/other'));

    self::assertSame([], $this->bodies);
  }
}
