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
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Tree Resource.
 *
 * GET <path>/v1/tree: the tree of the visible pages of the URL context of the request (PageVisibility), for the
 * navigation of the front-end: each page with its id, name (of its URL), path, URL and children, in the order of their
 * positions. A page whose parent is not visible is at the root. Two queries: the index of the URLs and the pages. No
 * element.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class TreeResource implements ApiResourceInterface
{
  /**
   * TreeResource constructor
   *
   * @param PageEntityManager           $pages
   * @param UrlIndex<object>            $urlIndex
   * @param UrlGenerator<object>        $urlGenerator
   * @param UrlContextProviderInterface $urlContextProvider
   * @param PageVisibility              $visibility
   */
  public function __construct(
    private PageEntityManager $pages,
    private UrlIndex $urlIndex,
    private UrlGenerator $urlGenerator,
    private UrlContextProviderInterface $urlContextProvider,
    private PageVisibility $visibility,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'tree';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The tree of the pages, for the navigation.';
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
      'items' => [
        'type' => 'object',
        'properties' => [
          'id' => ['type' => 'string'],
          'name' => ['type' => ['string', 'null']],
          'path' => ['type' => 'string'],
          'url' => ['type' => ['string', 'null'], 'format' => 'uri'],
          // A node of the tree, as the items of this schema
          'children' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.OpenApiBuilder::collectionSchemaName($this->getName()).'/items']],
        ],
        'required' => ['id', 'path', 'children'],
      ],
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
    /** @var array<string, IndexedUrl> $urls */
    $urls = [];
    foreach ($this->urlIndex->all($this->urlContextProvider->getCurrentContext()) as $url)
    {
      if (is_a($url->objectClass, PageInterface::class, true) && $this->visibility->isIndexedUrlVisible($url, $context))
      {
        $urls[$url->objectId] = $url;
      }
    }
    if ([] === $urls)
    {
      return [];
    }
    $ids = array_map(strval(...), array_keys($urls));
    $pages = $this->pages->selectByClosure(static function (QueryBuilder $queryBuilder) use ($ids): void {
      $queryBuilder->where('root.id IN (:ids)')->setParameter('ids', $ids);
    });

    /** @var array<string, array{position: int, parent: string|null}> $positions */
    $positions = [];
    foreach ($pages as $page)
    {
      if ($page instanceof PageInterface && isset($urls[$page->getId()]))
      {
        $parent = $page->getParent()?->getId();
        $positions[$page->getId()] = ['position' => $page->getPosition() ?? 0, 'parent' => null !== $parent && isset($urls[$parent]) ? $parent : null];
      }
    }
    uasort($positions, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);
    $children = [];
    foreach ($positions as $id => $position)
    {
      $children[$position['parent'] ?? ''][] = (string) $id;
    }

    return $this->nodes('', $children, $urls);
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    return null;
  }

  /**
   * nodes
   *
   * @param string                      $parent   Id of the parent, "" for the root
   * @param array<string, list<string>> $children Ids of the children by id of their parent
   * @param array<string, IndexedUrl>   $urls     URLs by id of their page
   *
   * @return list<array<string, mixed>>
   */
  private function nodes(string $parent, array $children, array $urls): array
  {
    $nodes = [];
    foreach ($children[$parent] ?? [] as $id)
    {
      $url = $urls[$id];
      $nodes[] = [
        'id' => $id,
        'name' => $url->getName(),
        'path' => '/'.$url->getPath(),
        'url' => $this->urlGenerator->generate($url, [], null, UrlGeneratorInterface::ABSOLUTE_URL),
        'children' => $this->nodes($id, $children, $urls),
      ];
    }

    return $nodes;
  }
}
