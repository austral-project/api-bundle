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
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;

/**
 * Austral Redirections Resource.
 *
 * GET <path>/v1/redirections: the active redirections of seo-bundle of the URL context of the request (domain and
 * language), for the front-end to apply them (RedirectionNormalizer: those whose destination is not valid are not
 * given). No element.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class RedirectionsResource implements ApiResourceInterface
{
  /**
   * RedirectionsResource constructor
   *
   * @param RedirectionEntityManager<object> $redirections
   * @param UrlContextProviderInterface      $urlContextProvider
   * @param RedirectionNormalizer            $normalizer
   */
  public function __construct(
    private RedirectionEntityManager $redirections,
    private UrlContextProviderInterface $urlContextProvider,
    private RedirectionNormalizer $normalizer,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'redirections';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The active redirections of the site, for the front-end to apply them.';
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): ?array
  {
    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return [
      'type' => 'array',
      'items' => self::schema(),
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionParameters(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function collection(ApiContext $context): mixed
  {
    $urlContext = $this->urlContextProvider->getCurrentContext();
    $found = $this->redirections->getRepository()?->findBy(
      ['isActive' => true, 'domainId' => $urlContext->domainId, 'language' => $urlContext->language],
      ['urlSource' => 'ASC'],
    ) ?? [];
    $redirections = [];
    foreach ($found as $redirection)
    {
      $normalized = $redirection instanceof RedirectionInterface ? $this->normalizer->normalize($redirection) : null;
      if (null !== $normalized)
      {
        $redirections[] = $normalized;
      }
    }

    return $redirections;
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    return null;
  }

  /**
   * schema
   * The OpenAPI schema of a redirection.
   *
   * @return array<string, mixed>
   */
  public static function schema(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        'source' => ['type' => 'string', 'example' => '/old-page'],
        'url' => ['type' => ['string', 'null'], 'description' => 'Absolute URL or path; null for a page gone (410).'],
        'status' => ['type' => 'integer', 'example' => 301],
      ],
      'required' => ['source', 'url', 'status'],
    ];
  }
}
