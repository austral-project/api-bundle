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

use Austral\Contracts\Translate\TranslateChildInterface;

/**
 * Austral Translation Webhook Relay.
 *
 * A translation changes its master: the title or the summary of a page is a change of the page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class TranslationWebhookRelay implements WebhookRelayInterface
{
  /**
   * {@inheritDoc}
   */
  public function supports(object $object): bool
  {
    return $object instanceof TranslateChildInterface;
  }

  /**
   * {@inheritDoc}
   */
  public function relay(object $object): ?object
  {
    return $object instanceof TranslateChildInterface ? $object->getMaster() : null;
  }
}
