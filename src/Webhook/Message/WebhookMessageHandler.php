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

namespace Austral\ApiBundle\Webhook\Message;

use Austral\ApiBundle\Webhook\WebhookException;
use Austral\ApiBundle\Webhook\WebhookSender;
use Austral\ApiBundle\Webhook\WebhookTargets;
use Psr\Log\LoggerInterface;

/**
 * Austral Webhook Message Handler.
 *
 * Handles a WebhookMessage (tag messenger.message_handler): calls the URL, with the key of its target now; a URL no
 * longer called is dropped. A call that fails throws its exception: Messenger retries it (retry_strategy of the
 * transport).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WebhookMessageHandler
{
  /**
   * WebhookMessageHandler constructor
   *
   * @param WebhookTargets       $targets
   * @param WebhookSender        $sender
   * @param LoggerInterface|null $logger
   */
  public function __construct(
    private WebhookTargets $targets,
    private WebhookSender $sender,
    private ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * __invoke
   *
   * @param WebhookMessage $message
   *
   * @return void
   *
   * @throws WebhookException when the call fails
   * @throws \JsonException   when the event cannot be encoded
   */
  public function __invoke(WebhookMessage $message): void
  {
    $domainId = $message->payload['domain'] ?? null;
    $target = $this->targets->find(\is_string($domainId) ? $domainId : null, $message->url);
    if (null === $target)
    {
      $this->logger?->notice('API webhook: {url} is no longer called, the event is dropped.', ['url' => $message->url]);

      return;
    }
    $this->sender->send($target, $message->payload);
  }
}
