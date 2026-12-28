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
 * Austral Webhook Subject Interface.
 *
 * The objects whose creation, change and deletion are sent to the webhooks, and their description. A service tagged
 * "austral_api.webhook_subject" (automatic for the classes of the application that implement it). describe() is called
 * after the flush for a creation or a change, before the deletion for a deletion.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface WebhookSubjectInterface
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
   * describe
   *
   * @param object $object
   *
   * @return WebhookContent|null Null when nothing is to send for this object
   */
  public function describe(object $object): ?WebhookContent;
}
