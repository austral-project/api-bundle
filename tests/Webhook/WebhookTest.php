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

use Austral\ApiBundle\Listener\WebhookDoctrineListener;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Austral\ApiBundle\Webhook\WebhookDispatcher;
use Austral\ApiBundle\Webhook\WebhookSender;
use Austral\ApiBundle\Webhook\WebhookTargets;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The webhooks without Messenger: the creation, the change and the deletion of a subject (an article of the
 * application), sent at the end of the request (sendPending(), kernel.terminate), to the URL of the configuration,
 * signed; a call that fails is logged, never thrown.
 */
#[CoversClass(WebhookDoctrineListener::class)]
#[CoversClass(WebhookDispatcher::class)]
#[CoversClass(WebhookSender::class)]
#[CoversClass(WebhookTargets::class)]
final class WebhookTest extends ApiTestCase
{
  /**
   * @var list<array{method: string, url: string, headers: list<string>, body: string}>
   */
  private array $calls = [];

  /**
   * {@inheritDoc}
   */
  public static function apiConfig(): array
  {
    return ['webhook' => ['url' => 'https://www.austral.test/api/revalidate', 'secret' => 'the-secret']];
  }

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    // The articles of ApiTestCase are sent at the end of the request: forgotten
    $this->service(WebhookDispatcher::class)->reset();
    $this->answer(200);
  }

  public function testTheEventsAreSentAfterTheFlushAtTheEndOfTheRequest(): void
  {
    $doctrine = $this->doctrine();
    $article = new Article('3', 'Demo');
    $doctrine->persist($article);
    $doctrine->flush();
    $article->setTitle('Demo of Austral');
    $doctrine->flush();

    self::assertSame([], $this->calls, 'Not before the end of the request.');

    $this->service(WebhookDispatcher::class)->sendPending();

    $calls = $this->calls();
    self::assertCount(2, $calls);
    [$created, $updated] = $calls;
    self::assertSame('POST', $created['method']);
    self::assertSame('https://www.austral.test/api/revalidate', $created['url']);
    self::assertSame([
      'event' => 'created',
      'type' => 'articles',
      'id' => '3',
      'urls' => ['https://www.austral.test/articles/3'],
      'domain' => null,
      'date' => '2026-06-01T10:00:00+00:00',
    ], json_decode($created['body'], true));
    self::assertContains('x-austral-event: created', $created['headers']);
    self::assertContains('x-austral-signature: sha256='.hash_hmac('sha256', $created['body'], 'the-secret'), $created['headers']);
    self::assertSame('updated', ((array) json_decode($updated['body'], true))['event'] ?? null);

    $this->calls = [];
    $doctrine->remove($article);
    $doctrine->flush();
    $this->service(WebhookDispatcher::class)->sendPending();

    $calls = $this->calls();
    self::assertCount(1, $calls);
    self::assertSame(['event' => 'deleted', 'id' => '3'], array_intersect_key((array) json_decode($calls[0]['body'], true), ['event' => true, 'id' => true]));
  }

  public function testACreationChangedInTheSameFlushIsSentOnce(): void
  {
    $doctrine = $this->doctrine();
    $article = new Article('4', 'Storybook of Austral');
    $doctrine->persist($article);
    $doctrine->flush();
    $doctrine->flush();

    $this->service(WebhookDispatcher::class)->sendPending();

    self::assertSame(['created'], array_map(static fn (array $call): mixed => ((array) json_decode($call['body'], true))['event'] ?? null, $this->calls()));
  }

  public function testTheEndOfTheRequestSendsThem(): void
  {
    $doctrine = $this->doctrine();
    $doctrine->persist(new Article('5', 'Austral Docs'));
    $doctrine->flush();

    $this->client->request('GET', '/api/v1/articles');

    self::assertCount(1, $this->calls(), 'kernel.terminate.');
  }

  public function testACallThatFailsNeverBreaksTheSave(): void
  {
    $this->answer(500);
    $doctrine = $this->doctrine();
    $doctrine->persist(new Article('6', 'Demo'));
    $doctrine->flush();

    $this->service(WebhookDispatcher::class)->sendPending();

    self::assertCount(1, $this->calls());
    self::assertNotNull($doctrine->find(Article::class, '6'));
  }

  public function testTheSignature(): void
  {
    self::assertSame('sha256='.hash_hmac('sha256', '{}', 'key'), WebhookSender::signature('{}', 'key'));
  }

  /**
   * calls
   * The calls of the webhooks since the beginning of the test, or since the last reset.
   *
   * @return list<array{method: string, url: string, headers: list<string>, body: string}>
   */
  private function calls(): array
  {
    return $this->calls;
  }

  /**
   * answer
   * The calls of the webhooks are kept and answered with this status.
   *
   * @param int $status
   *
   * @return void
   */
  private function answer(int $status): void
  {
    $client = static::getContainer()->get('http_client');
    self::assertInstanceOf(MockHttpClient::class, $client);
    $client->setResponseFactory(function (string $method, string $url, array $options) use ($status): MockResponse {
      $this->calls[] = [
        'method' => $method,
        'url' => $url,
        'headers' => array_values(array_map(static fn (mixed $header): string => strtolower(\is_scalar($header) ? (string) $header : ''), (array) ($options['headers'] ?? []))),
        'body' => \is_string($options['body'] ?? null) ? $options['body'] : '',
      ];

      return new MockResponse('', ['http_code' => $status]);
    });
  }
}
