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

namespace Austral\ApiBundle\Bridge\Seo;

use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Validator\UrlDestinationRules;

/**
 * Austral Redirection Normalizer.
 *
 * A redirection of seo-bundle for a front-end, with the rules of the website (WebsiteRequestProcessor of
 * website-bundle): its source ("/" and its path), its URL (the absolute URL of an allowed host,
 * seo.redirection.allowed_domains, or "/" and its internal path) and its status code; a redirection 410 has no URL. A
 * destination that is not valid is not given (null): the front-end answers 404.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RedirectionNormalizer
{
  /**
   * RedirectionNormalizer constructor
   *
   * @param SeoConfiguration $seoConfiguration
   */
  public function __construct(
    private SeoConfiguration $seoConfiguration,
  ) {
  }

  /**
   * normalize
   *
   * @param RedirectionInterface<object> $redirection
   *
   * @return array{source: string, url: string|null, status: int}|null Null when the destination is not valid
   */
  public function normalize(RedirectionInterface $redirection): ?array
  {
    $status = $redirection->getStatusCode();
    $source = '/'.ltrim((string) $redirection->getUrlSource(), '/');
    if (RedirectionInterface::STATUS_CODE_GONE === $status)
    {
      return ['source' => $source, 'url' => null, 'status' => $status];
    }
    $url = $this->url($redirection->getUrlDestination());

    return null !== $url ? ['source' => $source, 'url' => $url, 'status' => $status] : null;
  }

  /**
   * url
   * The URL of a destination: an absolute URL of an allowed host, or "/" and an internal path; null otherwise.
   *
   * @param string|null $destination
   *
   * @return string|null
   */
  private function url(?string $destination): ?string
  {
    if (null === $destination || '' === $destination)
    {
      return null;
    }
    if (UrlDestinationRules::hasScheme($destination))
    {
      $host = UrlDestinationRules::externalHost($destination);

      return null !== $host && \in_array($host, $this->allowedDomains(), true) ? $destination : null;
    }
    $url = '/'.ltrim($destination, '/');

    return UrlDestinationRules::isInternalPath($url) ? $url : null;
  }

  /**
   * allowedDomains
   * The hosts allowed as destination of a redirection (seo.redirection.allowed_domains), in lower case.
   *
   * @return list<string>
   */
  private function allowedDomains(): array
  {
    $allowedDomains = $this->seoConfiguration->get('redirection.allowed_domains', []);
    $hosts = [];
    foreach (\is_array($allowedDomains) ? $allowedDomains : [] as $domain)
    {
      if (\is_string($domain) && '' !== $domain)
      {
        $hosts[] = strtolower($domain);
      }
    }

    return $hosts;
  }
}
