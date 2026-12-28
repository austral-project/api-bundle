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

namespace Austral\ApiBundle\Bridge\Website;

use Austral\ApiBundle\Context\ApiContext;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;

/**
 * Austral Page Visibility.
 *
 * Whether a URL of seo-bundle is given by the API: a published URL, and a draft in preview (ApiContext::isPreview());
 * a protected URL (password, the effective access of the index: inherited from its parents) only in preview, the API
 * has no password.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class PageVisibility
{
  /**
   * PageVisibility constructor
   *
   * @param UrlIndex<object> $urlIndex
   */
  public function __construct(
    private UrlIndex $urlIndex,
  ) {
  }

  /**
   * statuses
   * The statuses given: published, and draft in preview.
   *
   * @param ApiContext $context
   *
   * @return list<PublicationStatus>
   */
  public static function statuses(ApiContext $context): array
  {
    return $context->isPreview() ? [PublicationStatus::Published, PublicationStatus::Draft] : [PublicationStatus::Published];
  }

  /**
   * isIndexedUrlVisible
   *
   * @param IndexedUrl $url
   * @param ApiContext $context
   *
   * @return bool
   */
  public function isIndexedUrlVisible(IndexedUrl $url, ApiContext $context): bool
  {
    return \in_array($url->getStatus(), self::statuses($context), true) && ($context->isPreview() || !$url->isProtected());
  }

  /**
   * isVisible
   * A URL of the database, its effective access read in the index (the access of the URL itself when the index does
   * not have it).
   *
   * @param UrlParameterInterface<object> $urlParameter
   * @param ApiContext                    $context
   *
   * @return bool
   */
  public function isVisible(UrlParameterInterface $urlParameter, ApiContext $context): bool
  {
    if (!\in_array($urlParameter->getStatus(), self::statuses($context), true))
    {
      return false;
    }
    if ($context->isPreview())
    {
      return true;
    }
    $indexedUrl = $this->urlIndex->findById($urlParameter->getId(), $urlParameter->getContext());

    return !($indexedUrl?->isProtected() ?? $urlParameter->getAccess()->isProtected());
  }
}
