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

/**
 * Austral Webhook Relay Interface.
 *
 * The content changed by the change of an object that is not a subject of the webhooks: the master of a translation
 * (its title, its summary), the owner of a block (a block or a value of a block saved alone). The change is sent as a
 * change ("updated") of the subject found by following the relays. A service tagged "austral_api.webhook_relay"
 * (automatic for the classes of the application that implement it).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface WebhookRelayInterface
{
  /**
   * supports
   *
   * @param object $object An entity saved or deleted by Doctrine
   *
   * @return bool
   */
  public function supports(object $object): bool;

  /**
   * relay
   * The object changed by the change of this one, null when there is none.
   *
   * @param object $object
   *
   * @return object|null
   */
  public function relay(object $object): ?object;
}
