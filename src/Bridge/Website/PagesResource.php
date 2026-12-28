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

use Austral\ApiBundle\Bridge\Seo\RedirectionNormalizer;
use Austral\ApiBundle\Bridge\Seo\RedirectionsResource;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use Doctrine\ORM\NonUniqueResultException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Pages Resource.
 *
 * The pages of website-bundle, in the URL context of the request (domain and language):
 * - GET <path>/v1/pages?url=/about: the page of a path, as the website finds it (UrlResolver of seo-bundle, see
 *   WebsiteRequestProcessor::preparePage()); an active redirection of the path is given as {"redirect": {"url",
 *   "status"}} (RedirectionNormalizer, a destination not valid is a 404);
 * - GET <path>/v1/pages: the light list of the pages (id, name, path, URL);
 * - GET <path>/v1/pages/{id}: a page by its id.
 * A page is given when its URL is visible (PageVisibility: published, draft in preview, protected in preview only).
 * The data of a page: its id, keyname, name, title (H1), summary, template, homepage, parent, language, status, path and
 * URL, completed by the normalizer extensions (ApiNormalizer: blocks, SEO, images).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class PagesResource implements ApiResourceInterface
{
  /**
   * Name of the resource.
   */
  public const string NAME = 'pages';

  /**
   * Query parameter of the path of a page.
   */
  public const string PARAMETER_URL = 'url';

  /**
   * PagesResource constructor
   *
   * @param PageEntityManager                 $pages
   * @param UrlParameterEntityManager<object> $urlParameters
   * @param UrlResolver<object>               $urlResolver
   * @param UrlIndex<object>                  $urlIndex
   * @param UrlGenerator<object>              $urlGenerator
   * @param UrlObjectRegistry<object>         $urlObjectRegistry
   * @param UrlContextProviderInterface       $urlContextProvider
   * @param WebsiteConfiguration              $websiteConfiguration
   * @param PageVisibility                    $visibility
   * @param RedirectionNormalizer             $redirectionNormalizer
   * @param ApiNormalizer                     $normalizer
   */
  public function __construct(
    private PageEntityManager $pages,
    private UrlParameterEntityManager $urlParameters,
    private UrlResolver $urlResolver,
    private UrlIndex $urlIndex,
    private UrlGenerator $urlGenerator,
    private UrlObjectRegistry $urlObjectRegistry,
    private UrlContextProviderInterface $urlContextProvider,
    private WebsiteConfiguration $websiteConfiguration,
    private PageVisibility $visibility,
    private RedirectionNormalizer $redirectionNormalizer,
    private ApiNormalizer $normalizer,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return self::NAME;
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The pages of the site: the page of a path (?url=), the list of the pages, a page by its id.';
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        'id' => ['type' => 'string'],
        'keyname' => ['type' => ['string', 'null']],
        'name' => ['type' => ['string', 'null']],
        'title' => ['type' => ['string', 'null'], 'description' => 'Title of the page (H1).'],
        'summary' => ['type' => ['string', 'null']],
        'template' => ['type' => 'string'],
        'isHomepage' => ['type' => 'boolean'],
        'parent' => ['type' => ['string', 'null'], 'description' => 'Id of the parent page.'],
        'language' => ['type' => 'string'],
        'status' => ['type' => 'string', 'enum' => ['published', 'draft']],
        'path' => ['type' => 'string', 'example' => '/about'],
        'url' => ['type' => ['string', 'null'], 'format' => 'uri'],
        'blocks' => ['type' => 'object', 'description' => 'The blocks by area (content-block-bundle).', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'object']]],
        'seo' => ['type' => 'object', 'description' => 'The SEO of the page (seo-bundle).'],
        'images' => ['type' => 'object', 'description' => 'The images by field (entity-file-bundle).'],
      ],
      'required' => ['id', 'language', 'status', 'path'],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return [
      'oneOf' => [
        [
          'type' => 'array',
          'description' => 'Without ?url=: the list of the pages.',
          'items' => [
            'type' => 'object',
            'properties' => [
              'id' => ['type' => 'string'],
              'name' => ['type' => ['string', 'null']],
              'path' => ['type' => 'string'],
              'url' => ['type' => ['string', 'null'], 'format' => 'uri'],
            ],
          ],
        ],
        OpenApiBuilder::itemReference($this->getName()),
        [
          'type' => 'object',
          'description' => 'With ?url=: the redirection of the path.',
          'properties' => ['redirect' => RedirectionsResource::schema()],
          'required' => ['redirect'],
        ],
      ],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionParameters(): array
  {
    return [
      ['name' => self::PARAMETER_URL, 'in' => 'query', 'required' => false, 'description' => 'Path of a page (/about, / for the homepage): the page, or its redirection.', 'schema' => ['type' => 'string']],
    ];
  }

  /**
   * {@inheritDoc}
   *
   * @throws NonUniqueResultException
   */
  public function collection(ApiContext $context): mixed
  {
    $path = $context->getQuery(self::PARAMETER_URL);

    return null === $path ? $this->list($context) : $this->byPath($path, $context);
  }

  /**
   * {@inheritDoc}
   *
   * @throws NonUniqueResultException
   */
  public function item(ApiContext $context, string $id): mixed
  {
    $page = $this->pages->retrieveById($id);
    if (!$page instanceof PageInterface)
    {
      return null;
    }
    $urlParameter = $this->urlParameters->getRepository()?->retrieveByObject($this->urlObjectRegistry->getObjectClass($page), $page->getId(), $this->urlContextProvider->getCurrentContext());

    return null !== $urlParameter ? $this->page($urlParameter, $context) : null;
  }

  /**
   * list
   * The visible pages of the URL context, by path.
   *
   * @param ApiContext $context
   *
   * @return list<array<string, mixed>>
   */
  private function list(ApiContext $context): array
  {
    $pages = [];
    foreach ($this->urlIndex->all($this->urlContextProvider->getCurrentContext()) as $url)
    {
      if (is_a($url->objectClass, PageInterface::class, true) && $this->visibility->isIndexedUrlVisible($url, $context))
      {
        $pages[] = [
          'id' => $url->objectId,
          'name' => $url->getName(),
          'path' => '/'.$url->getPath(),
          'url' => $this->urlGenerator->generate($url, [], null, UrlGeneratorInterface::ABSOLUTE_URL),
        ];
      }
    }

    return $pages;
  }

  /**
   * byPath
   * The page of a path, or its redirection.
   *
   * @param string     $path
   * @param ApiContext $context
   *
   * @return array<string, mixed>|null
   *
   * @throws NonUniqueResultException
   */
  private function byPath(string $path, ApiContext $context): ?array
  {
    $resolved = $this->urlResolver->resolve($path);
    if ($resolved instanceof RedirectionInterface)
    {
      $redirect = $this->redirectionNormalizer->normalize($resolved);

      return null !== $redirect ? ['redirect' => $redirect] : null;
    }

    return null !== $resolved ? $this->page($resolved, $context) : null;
  }

  /**
   * page
   * The data of the page of a URL, null when the URL is not visible or its object is not a page.
   *
   * @param UrlParameterInterface<object> $urlParameter
   * @param ApiContext                    $context
   *
   * @return array<string, mixed>|null
   *
   * @throws NonUniqueResultException
   */
  private function page(UrlParameterInterface $urlParameter, ApiContext $context): ?array
  {
    if (!$this->visibility->isVisible($urlParameter, $context))
    {
      return null;
    }
    // The page in the language of its URL
    $page = $this->urlResolver->resolveObject($urlParameter);
    if (!$page instanceof PageInterface)
    {
      return null;
    }

    return $this->normalizer->normalize($page, [
      'id' => $page->getId(),
      'keyname' => $page->getKeyname(),
      'name' => $page->getName(),
      'title' => $page->getRefH1OrDefault(),
      'summary' => $page->getSummary(),
      'template' => $this->websiteConfiguration->templateOf($page),
      'isHomepage' => $page->getIsHomepage(),
      'parent' => $page->getParent()?->getId(),
      'language' => $urlParameter->getLanguage(),
      'status' => $urlParameter->getStatus()->value,
      'path' => '/'.$urlParameter->getPath(),
      'url' => $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL),
    ], $context);
  }
}
