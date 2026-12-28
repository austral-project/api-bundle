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
 * Austral Webhook Targets.
 *
 * The URLs called for a content: those of the providers (tag austral_api.webhook_target_provider), the URL of the
 * configuration (austral_api.webhook.url and .secret) when they give none. A URL is called once.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebhookTargets
{
  /**
   * WebhookTargets constructor
   *
   * @param iterable<WebhookTargetProviderInterface> $providers
   * @param string|null                              $url       austral_api.webhook.url
   * @param string|null                              $secret    austral_api.webhook.secret
   */
  public function __construct(
    private readonly iterable $providers = [],
    private readonly ?string $url = null,
    #[\SensitiveParameter] private readonly ?string $secret = null,
  ) {
  }

  /**
   * forDomain
   *
   * @param string|null $domainId Id of the domain of the content, null for every domain
   *
   * @return list<WebhookTarget>
   */
  public function forDomain(?string $domainId): array
  {
    $targets = [];
    foreach ($this->providers as $provider)
    {
      foreach ($provider->getTargets($domainId) as $target)
      {
        $targets[$target->url] ??= $target;
      }
    }
    $url = trim((string) $this->url);
    if ([] === $targets && '' !== $url)
    {
      $targets[$url] = new WebhookTarget($url, (string) $this->secret);
    }

    return array_values($targets);
  }

  /**
   * find
   * The target of a URL for a content of a domain, null when it is no longer called (changed since the call was put in
   * the queue).
   *
   * @param string|null $domainId
   * @param string      $url
   *
   * @return WebhookTarget|null
   */
  public function find(?string $domainId, string $url): ?WebhookTarget
  {
    foreach ($this->forDomain($domainId) as $target)
    {
      if ($target->url === $url)
      {
        return $target;
      }
    }

    return null;
  }
}
