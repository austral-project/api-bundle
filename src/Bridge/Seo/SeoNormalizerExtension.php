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

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\Contracts\Entity\EntityInterface;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Seo\SeoMetadata;
use Doctrine\ORM\NonUniqueResultException;

/**
 * Austral Seo Normalizer Extension.
 *
 * "seo" in the data of an object with a URL (#[UrlParameterObject] of seo-bundle) in the URL context of the request:
 * the title, the description, the canonical URL, the robots, the image, Open Graph, Twitter, the alternates (hreflang)
 * and the JSON-LD of SeoMetadata, as on the page of the website.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class SeoNormalizerExtension implements ApiNormalizerExtensionInterface
{
  /**
   * SeoNormalizerExtension constructor
   *
   * @param SeoMetadata<object>               $seoMetadata
   * @param UrlParameterEntityManager<object> $urlParameters
   * @param UrlObjectRegistry<object>         $urlObjectRegistry
   * @param UrlContextProviderInterface       $urlContextProvider
   */
  public function __construct(
    private SeoMetadata $seoMetadata,
    private UrlParameterEntityManager $urlParameters,
    private UrlObjectRegistry $urlObjectRegistry,
    private UrlContextProviderInterface $urlContextProvider,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(object $object, ApiContext $context): bool
  {
    return $object instanceof EntityInterface && $this->urlObjectRegistry->isMapped($object);
  }

  /**
   * {@inheritDoc}
   *
   * @throws NonUniqueResultException
   */
  public function extend(object $object, array $data, ApiContext $context): array
  {
    if (!$object instanceof EntityInterface)
    {
      return $data;
    }
    $urlParameter = $this->urlParameters->getRepository()?->retrieveByObject($this->urlObjectRegistry->getObjectClass($object), (string) $object->getId(), $this->urlContextProvider->getCurrentContext());
    if (null === $urlParameter)
    {
      return $data;
    }
    $this->seoMetadata->setUrlParameter($urlParameter);
    try
    {
      $jsonLd = $this->seoMetadata->getJsonLd();
      $data['seo'] = [
        'title' => $this->seoMetadata->getTitle(),
        'description' => $this->seoMetadata->getDescription(),
        'canonical' => $this->seoMetadata->getCanonical(),
        'robots' => $this->seoMetadata->getRobots(),
        'image' => $this->seoMetadata->getImage(),
        'openGraph' => $this->seoMetadata->getOpenGraph(),
        'twitter' => $this->seoMetadata->getTwitter(),
        'alternates' => $this->seoMetadata->getAlternates(),
        'jsonLd' => null !== $jsonLd ? json_decode($jsonLd, true) : null,
      ];
    }
    finally
    {
      $this->seoMetadata->setUrlParameter(null);
    }

    return $data;
  }
}
