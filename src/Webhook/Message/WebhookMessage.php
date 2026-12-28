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

/**
 * Austral Webhook Message.
 *
 * A call of a webhook sent through Messenger: the event and the URL called. The key of the signature is not in the
 * message (nor in the queue): the handler finds it again (WebhookTargets::find()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WebhookMessage
{
  /**
   * WebhookMessage constructor
   *
   * @param array<string, mixed> $payload The event (event, type, id, urls, domain, date)
   * @param string               $url
   */
  public function __construct(
    public array $payload,
    public string $url,
  ) {
  }
}
