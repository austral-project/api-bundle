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
 * Austral Webhook Target Provider Interface.
 *
 * The URLs called for a content of a domain (the bridge of domain-bundle gives those of the domains). A service
 * tagged "austral_api.webhook_target_provider" (automatic for the classes of the application that implement it). When
 * no provider gives a URL, the URL of the configuration is called (austral_api.webhook.url).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface WebhookTargetProviderInterface
{
  /**
   * getTargets
   *
   * @param string|null $domainId Id of the domain of the content, null for every domain
   *
   * @return iterable<WebhookTarget>
   */
  public function getTargets(?string $domainId): iterable;
}
