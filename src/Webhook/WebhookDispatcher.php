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

namespace Austral\ApiBundle\Webhook;

use Austral\ApiBundle\Webhook\Message\WebhookMessage;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Webhook Dispatcher.
 *
 * The events of the contents saved by a flush (WebhookDoctrineListener), sent to their targets (WebhookTargets) when
 * the flush is done: through Messenger when it is installed (a WebhookMessage by target, sent asynchronously when the
 * application routes it to a transport, Messenger retries it), else directly at the end of the request or of the
 * command (kernel.terminate, console.terminate). A call that fails is logged (without the key of the signature), it
 * never breaks the save. The events not sent are forgotten between two requests (kernel.reset).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class WebhookDispatcher implements ResetInterface
{
  /**
   * Event of a content created.
   */
  public const string EVENT_CREATED = 'created';

  /**
   * Event of a content changed (published and unpublished included).
   */
  public const string EVENT_UPDATED = 'updated';

  /**
   * Event of a content deleted.
   */
  public const string EVENT_DELETED = 'deleted';

  /**
   * @var array<string, array<string, mixed>> Events of the flush in progress, by type, id and event
   */
  private array $events = [];

  /**
   * @var list<array{0: WebhookTarget, 1: array<string, mixed>}> Calls waiting for the end of the request
   */
  private array $pending = [];

  /**
   * WebhookDispatcher constructor
   *
   * @param WebhookTargets           $targets
   * @param WebhookSender            $sender
   * @param MessageBusInterface|null $bus     The bus of Messenger, null without Messenger
   * @param ClockInterface|null      $clock
   * @param LoggerInterface|null     $logger
   */
  public function __construct(
    private readonly WebhookTargets $targets,
    private readonly WebhookSender $sender,
    private readonly ?MessageBusInterface $bus = null,
    private readonly ?ClockInterface $clock = null,
    private readonly ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * add
   * An event of a content: the same event of the same content is sent once; a content created then changed by the
   * same flush is sent as created.
   *
   * @param string         $event   EVENT_*
   * @param WebhookContent $content
   *
   * @return void
   */
  public function add(string $event, WebhookContent $content): void
  {
    $key = $content->type.'|'.$content->id;
    if (self::EVENT_UPDATED === $event && isset($this->events[$key.'|'.self::EVENT_CREATED]))
    {
      return;
    }
    $this->events[$key.'|'.$event] = [
      'event' => $event,
      'type' => $content->type,
      'id' => $content->id,
      'urls' => $content->urls,
      'domain' => $content->domainId,
      'date' => ($this->clock?->now() ?? new \DateTimeImmutable())->format(\DATE_ATOM),
    ];
  }

  /**
   * dispatch
   * Sends the events added since the last call, after a flush.
   *
   * @return void
   */
  public function dispatch(): void
  {
    $events = $this->events;
    $this->events = [];
    foreach ($events as $payload)
    {
      $domainId = $payload['domain'];
      foreach ($this->targets->forDomain(\is_string($domainId) ? $domainId : null) as $target)
      {
        if (null === $this->bus)
        {
          $this->pending[] = [$target, $payload];
          continue;
        }
        try
        {
          $this->bus->dispatch(new WebhookMessage($payload, $target->url));
        }
        catch (\Throwable $exception)
        {
          $this->log($target, $payload, $exception);
        }
      }
    }
  }

  /**
   * sendPending
   * Listener of kernel.terminate and console.terminate: the calls waiting, without Messenger.
   *
   * @return void
   */
  public function sendPending(): void
  {
    $pending = $this->pending;
    $this->pending = [];
    foreach ($pending as [$target, $payload])
    {
      try
      {
        $this->sender->send($target, $payload);
      }
      catch (\Throwable $exception)
      {
        $this->log($target, $payload, $exception);
      }
    }
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->events = [];
    $this->pending = [];
  }

  /**
   * log
   *
   * @param WebhookTarget        $target
   * @param array<string, mixed> $payload
   * @param \Throwable           $exception
   *
   * @return void
   */
  private function log(WebhookTarget $target, array $payload, \Throwable $exception): void
  {
    $this->logger?->error('API webhook: the event {event} of {type} {id} was not sent to {url}: {message}', [
      'event' => $payload['event'] ?? null,
      'type' => $payload['type'] ?? null,
      'id' => $payload['id'] ?? null,
      'url' => $target->url,
      'message' => $exception->getMessage(),
    ]);
  }
}
