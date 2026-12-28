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

namespace Austral\ApiBundle\Tests\Fixtures\Resource;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Austral Article Resource of the tests.
 *
 * A resource of the application (tagged by the autoconfiguration): the published articles, the drafts in preview.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ArticleResource implements ApiResourceInterface
{
  /**
   * ArticleResource constructor
   *
   * @param EntityManagerInterface $doctrine
   * @param ApiNormalizer          $normalizer
   */
  public function __construct(
    private EntityManagerInterface $doctrine,
    private ApiNormalizer $normalizer,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'articles';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The articles.';
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): array
  {
    return ['type' => 'object', 'properties' => ['id' => ['type' => 'string'], 'title' => ['type' => 'string']]];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return ['type' => 'array', 'items' => OpenApiBuilder::itemReference($this->getName())];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionParameters(): array
  {
    return [['name' => 'search', 'in' => 'query', 'required' => false, 'schema' => ['type' => 'string']]];
  }

  /**
   * {@inheritDoc}
   */
  public function collection(ApiContext $context): mixed
  {
    $articles = [];
    foreach ($this->doctrine->getRepository(Article::class)->findBy([], ['id' => 'ASC']) as $article)
    {
      if ($article->isPublished() || $context->isPreview())
      {
        $articles[] = $this->normalize($article, $context);
      }
    }

    return $articles;
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    $article = $this->doctrine->find(Article::class, $id);

    return null !== $article && ($article->isPublished() || $context->isPreview()) ? $this->normalize($article, $context) : null;
  }

  /**
   * normalize
   *
   * @param Article    $article
   * @param ApiContext $context
   *
   * @return array<string, mixed>
   */
  private function normalize(Article $article, ApiContext $context): array
  {
    return $this->normalizer->normalize($article, ['id' => $article->getId(), 'title' => $article->getTitle()], $context);
  }
}
