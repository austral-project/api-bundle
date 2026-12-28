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

namespace Austral\ApiBundle\Bridge\Domain;

use Austral\ApiBundle\Webhook\WebhookTarget;
use Austral\ApiBundle\Webhook\WebhookTargetProviderInterface;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;

/**
 * Austral Domain Webhook Target Provider.
 *
 * The webhook of a domain, set in its form in the admin (DomainFormListener): the keys api_webhook_url and
 * api_webhook_secret of its configuration (Domain::getConfigKey()). A domain of a language uses the webhook of its
 * master domain. A content of every domain (null) calls the webhook of each site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DomainWebhookTargetProvider implements WebhookTargetProviderInterface
{
  /**
   * Key of the configuration of a domain: the URL of its webhook.
   */
  public const string KEY_URL = 'api_webhook_url';

  /**
   * Key of the configuration of a domain: the key of the signature of its webhook.
   */
  public const string KEY_SECRET = 'api_webhook_secret';

  /**
   * DomainWebhookTargetProvider constructor
   *
   * @param DomainsManagement<object> $domainsManagement
   */
  public function __construct(
    private DomainsManagement $domainsManagement,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getTargets(?string $domainId): iterable
  {
    if (null !== $domainId)
    {
      $domain = $this->domainsManagement->getDomainById($domainId);
      $site = null !== $domain && $domain->getIsTranslate() ? $domain->getMaster() : $domain;
      $target = null !== $site ? self::target($site) : null;

      return null !== $target ? [$target] : [];
    }
    $targets = [];
    foreach ($this->domainsManagement->getDomainsWithoutVirtual() as $domain)
    {
      $target = !$domain->getIsTranslate() ? self::target($domain) : null;
      if (null !== $target)
      {
        $targets[] = $target;
      }
    }

    return $targets;
  }

  /**
   * target
   *
   * @param DomainInterface<object> $domain
   *
   * @return WebhookTarget|null Null when the domain has no webhook
   */
  public static function target(DomainInterface $domain): ?WebhookTarget
  {
    $url = $domain->getConfigKey(self::KEY_URL);
    $secret = $domain->getConfigKey(self::KEY_SECRET);

    return \is_string($url) && '' !== trim($url) ? new WebhookTarget(trim($url), \is_string($secret) ? $secret : '') : null;
  }
}
