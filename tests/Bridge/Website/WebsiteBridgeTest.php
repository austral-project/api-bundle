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

namespace Austral\ApiBundle\Tests\Bridge\Website;

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ApiBundle\Bridge\Seo\RedirectionNormalizer;
use Austral\ApiBundle\Bridge\Website\ConfigFormListener;
use Austral\ApiBundle\Bridge\Website\ConfigResource;
use Austral\ApiBundle\Bridge\Website\PagesResource;
use Austral\ApiBundle\Bridge\Website\PageVisibility;
use Austral\ApiBundle\Bridge\Website\PageWebhookSubject;
use Austral\ApiBundle\Bridge\Website\TreeResource;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\Contracts\Enum\PublicationStatus;
use Austral\FormBundle\Mapper\FormMapper;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Enum\UrlAccess;
use Austral\SeoBundle\Index\IndexedUrl;
use Austral\SeoBundle\Index\UrlIndex;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\SeoBundle\Routing\UrlResolver;
use Austral\WebsiteBundle\Config\ConfigVariable;
use Austral\WebsiteBundle\Configuration\WebsiteConfiguration;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Austral\WebsiteBundle\EntityManager\PageEntityManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The bridge with website-bundle: the pages (by path, the list, by id, the redirection of a path), the visibility (the
 * drafts and the protected pages in preview only), the tree, the variables and the webhook of the pages.
 */
#[CoversClass(PagesResource::class)]
#[CoversClass(PageVisibility::class)]
#[CoversClass(TreeResource::class)]
#[CoversClass(ConfigResource::class)]
#[CoversClass(ConfigFormListener::class)]
#[CoversClass(PageWebhookSubject::class)]
final class WebsiteBridgeTest extends TestCase
{
  /**
   * The context of the tests.
   */
  private UrlContext $urlContext;

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->urlContext = new UrlContext(null, 'fr');
  }

  public function testTheVisibility(): void
  {
    $visibility = new PageVisibility($this->index([$this->indexed('2', 'protected', PublicationStatus::Published, UrlAccess::Protected)]));
    $public = $this->context();
    $preview = $this->context(true);

    self::assertTrue($visibility->isVisible($this->urlParameter('1', '', PublicationStatus::Published), $public));
    self::assertFalse($visibility->isVisible($this->urlParameter('1', '', PublicationStatus::Draft), $public), 'A draft.');
    self::assertTrue($visibility->isVisible($this->urlParameter('1', '', PublicationStatus::Draft), $preview));
    self::assertFalse($visibility->isVisible($this->urlParameter('1', '', PublicationStatus::Unpublished), $preview));
    self::assertFalse($visibility->isVisible($this->urlParameter('2', 'protected', PublicationStatus::Published), $public), 'The effective access of the index.');
    self::assertTrue($visibility->isVisible($this->urlParameter('2', 'protected', PublicationStatus::Published), $preview));
    self::assertFalse($visibility->isVisible($this->urlParameter('3', 'own', PublicationStatus::Published, UrlAccess::Protected), $public), 'The access of the URL when the index does not have it.');
  }

  public function testThePageOfAPath(): void
  {
    $page = $this->page('1', 'Austral');
    $urlParameter = $this->urlParameter('1', 'about', PublicationStatus::Published);
    $resolver = $this->createMock(UrlResolver::class);
    $resolver->method('resolve')->willReturnCallback(fn (string $path): UrlParameterInterface|RedirectionInterface|null => match ($path)
    {
      '/about' => $urlParameter,
      '/old' => $this->redirection('old', 'about'),
      default => null,
    });
    $resolver->method('resolveObject')->willReturn($page);
    $resource = $this->pages($resolver);

    $data = $resource->collection($this->context(false, ['url' => '/about']));

    self::assertIsArray($data);
    self::assertSame([
      'id' => '1',
      'keyname' => 'page-1',
      'name' => 'Austral',
      'title' => 'Austral H1',
      'summary' => null,
      'template' => 'default',
      'isHomepage' => false,
      'parent' => null,
      'language' => 'fr',
      'status' => 'published',
      'path' => '/about',
      'url' => 'https://www.austral.test/about',
      'extended' => true,
    ], $data);
    self::assertSame(['redirect' => ['source' => '/old', 'url' => '/about', 'status' => 301]], $resource->collection($this->context(false, ['url' => '/old'])));
    self::assertNull($resource->collection($this->context(false, ['url' => '/unknown'])));
  }

  public function testTheListOfThePagesAndThePageOfAnId(): void
  {
    $index = $this->index([
      $this->indexed('1', '', PublicationStatus::Published),
      $this->indexed('2', 'draft', PublicationStatus::Draft),
      $this->indexed('3', 'protected', PublicationStatus::Published, UrlAccess::Protected),
      new IndexedUrl('u-9', \stdClass::class, '9', $this->urlContext, 'other', 'Other', PublicationStatus::Published, UrlAccess::Public),
    ]);
    $resolver = $this->createMock(UrlResolver::class);
    $resolver->method('resolveObject')->willReturn($this->page('2', 'Storybook'));
    $repository = $this->createMock(UrlParameterRepository::class);
    $repository->method('retrieveByObject')->willReturn($this->urlParameter('2', 'draft', PublicationStatus::Draft));
    $resource = $this->pages($resolver, $index, $repository, $this->page('2', 'Storybook'));

    $list = $resource->collection($this->context());

    self::assertSame([['id' => '1', 'name' => 'Name 1', 'path' => '/', 'url' => 'https://www.austral.test/']], $list, 'Published, public, pages only.');
    self::assertIsArray($resource->collection($this->context(true)));
    self::assertSame(['1', '2', '3'], array_column((array) $resource->collection($this->context(true)), 'id'), 'In preview.');
    self::assertNull($resource->item($this->context(), '2'), 'A draft.');
    self::assertSame('draft', $resource->item($this->context(true), '2')['status'] ?? null);
  }

  public function testTheTree(): void
  {
    $home = $this->page('1', 'Home', null, 1);
    $about = $this->page('2', 'About', $home, 2);
    $team = $this->page('3', 'Team', $about, 1);
    $news = $this->page('4', 'News', $home, 1);
    $hidden = $this->page('5', 'Hidden', $home, 3);
    $child = $this->page('6', 'Child of hidden', $hidden, 1);
    $index = $this->index([
      $this->indexed('1', '', PublicationStatus::Published),
      $this->indexed('2', 'about', PublicationStatus::Published),
      $this->indexed('3', 'about/team', PublicationStatus::Published),
      $this->indexed('4', 'news', PublicationStatus::Published),
      $this->indexed('5', 'hidden', PublicationStatus::Draft),
      $this->indexed('6', 'hidden/child', PublicationStatus::Published),
    ]);
    $pages = $this->createMock(PageEntityManager::class);
    $pages->method('selectByClosure')->willReturn([$home, $about, $team, $news, $hidden, $child]);
    $resource = new TreeResource($pages, $index, $this->generator(), $this->contexts(), new PageVisibility($index));

    $tree = $resource->collection($this->context());

    self::assertIsArray($tree);
    self::assertSame(['1', '6'], array_column($tree, 'id'), 'The child of a page not visible is at the root.');
    self::assertSame(['4', '2'], array_column($tree[0]['children'], 'id'), 'By position.');
    self::assertSame('/about/team', $tree[0]['children'][1]['children'][0]['path']);
    self::assertSame([], $tree[0]['children'][1]['children'][0]['children']);
  }

  public function testTheVariables(): void
  {
    $variables = $this->createMock(ConfigVariable::class);
    $variables->method('getAllVariables')->willReturn([
      'site.name' => ['key' => 'site.name', 'label' => 'Name', 'type' => 'text', 'value' => 'Austral', 'object' => null, 'exposed' => true],
      'site.index' => ['key' => 'site.index', 'label' => 'Index', 'type' => 'boolean', 'value' => true, 'object' => null, 'exposed' => true],
      'service.key' => ['key' => 'service.key', 'label' => 'Key', 'type' => 'text', 'value' => 'not-for-the-api', 'object' => null, 'exposed' => false],
    ]);
    $resource = new ConfigResource($variables);

    self::assertEquals((object) ['site.name' => ['type' => 'text', 'value' => 'Austral'], 'site.index' => ['type' => 'boolean', 'value' => true]], $resource->collection($this->context()));
  }

  public function testTheFieldOfTheFormOfAVariable(): void
  {
    $module = new Module(ModuleDefinition::fromArray(['key' => 'config', 'path' => 'config']), new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class)));
    $config = $this->createStub(ConfigInterface::class);
    $mapper = new FormMapper('config', null, $config);

    new ConfigFormListener()->formConfigure(new FormAdminEvent($module, Request::create('/'), $mapper, $config, false));

    self::assertTrue($mapper->hasField(ConfigFormListener::FIELD));

    $other = new FormMapper('other');
    new ConfigFormListener()->formConfigure(new FormAdminEvent($module, Request::create('/'), $other, new \stdClass(), false));
    self::assertFalse($other->hasField(ConfigFormListener::FIELD), 'Only the form of a variable.');
  }

  public function testTheWebhookOfThePages(): void
  {
    $repository = $this->createMock(UrlParameterRepository::class);
    $repository->method('selectByObject')->willReturn([$this->urlParameter('1', 'about', PublicationStatus::Published, domainId: 'austral'), $this->urlParameter('1', 'a-propos', PublicationStatus::Published, domainId: 'austral')]);
    $urlParameters = $this->createMock(UrlParameterEntityManager::class);
    $urlParameters->method('getRepository')->willReturn($repository);
    $subject = new PageWebhookSubject($urlParameters, $this->registry(), $this->generator());
    $page = $this->page('1', 'About');
    $url = $this->urlParameter('1', 'about', PublicationStatus::Unpublished, objectClass: PageInterface::class);

    self::assertTrue($subject->supports($page));
    self::assertTrue($subject->supports($url), 'A URL of a page: its publication.');
    self::assertFalse($subject->supports($this->urlParameter('1', 'other', PublicationStatus::Published, objectClass: \stdClass::class)));
    $content = $subject->describe($page);
    self::assertNotNull($content);
    self::assertSame(['pages', '1', ['https://www.austral.test/about', 'https://www.austral.test/a-propos'], 'austral'], [$content->type, $content->id, $content->urls, $content->domainId]);
    $content = $subject->describe($url);
    self::assertNotNull($content);
    self::assertSame(['1', ['https://www.austral.test/about'], null], [$content->id, $content->urls, $content->domainId]);
  }

  /**
   * pages
   *
   * @param UrlResolver<object>                 $resolver
   * @param UrlIndex<object>|null               $index
   * @param UrlParameterRepository<object>|null $repository
   * @param PageInterface|null                  $page       The page of retrieveById()
   *
   * @return PagesResource
   */
  private function pages(UrlResolver $resolver, ?UrlIndex $index = null, ?UrlParameterRepository $repository = null, ?PageInterface $page = null): PagesResource
  {
    $index ??= $this->index([]);
    $pages = $this->createMock(PageEntityManager::class);
    $pages->method('retrieveById')->willReturn($page);
    $urlParameters = $this->createMock(UrlParameterEntityManager::class);
    $urlParameters->method('getRepository')->willReturn($repository);
    $website = $this->createMock(WebsiteConfiguration::class);
    $website->method('templateOf')->willReturn('default');
    $seo = $this->createMock(SeoConfiguration::class);
    $seo->method('get')->willReturn([]);
    // An extension of the data of the pages, as the bridges add their own
    $extension = new class implements ApiNormalizerExtensionInterface {
      /**
       * {@inheritDoc}
       */
      public function supports(object $object, ApiContext $context): bool
      {
        return $object instanceof PageInterface;
      }

      /**
       * {@inheritDoc}
       */
      public function extend(object $object, array $data, ApiContext $context): array
      {
        return $data + ['extended' => true];
      }
    };

    return new PagesResource($pages, $urlParameters, $resolver, $index, $this->generator(), $this->registry(), $this->contexts(), $website, new PageVisibility($index), new RedirectionNormalizer($seo), new ApiNormalizer([$extension]));
  }

  /**
   * context
   *
   * @param bool                  $preview
   * @param array<string, string> $query
   *
   * @return ApiContext
   */
  private function context(bool $preview = false, array $query = []): ApiContext
  {
    return ApiContext::fromRequest(Request::create('/api/v1/pages', 'GET', $query), $preview ? $this->token() : null);
  }

  /**
   * page
   *
   * @param string             $id
   * @param string             $name
   * @param PageInterface|null $parent
   * @param int                $position
   *
   * @return PageInterface&MockObject
   */
  private function page(string $id, string $name, ?PageInterface $parent = null, int $position = 0): PageInterface
  {
    $page = $this->createMock(PageInterface::class);
    $page->method('getId')->willReturn($id);
    $page->method('getKeyname')->willReturn("page-{$id}");
    $page->method('getName')->willReturn($name);
    $page->method('getRefH1OrDefault')->willReturn("{$name} H1");
    $page->method('getParent')->willReturn($parent);
    $page->method('getPosition')->willReturn($position);

    return $page;
  }

  /**
   * urlParameter
   *
   * @param string            $objectId
   * @param string            $path
   * @param PublicationStatus $status
   * @param UrlAccess         $access
   * @param string|null       $domainId
   * @param string            $objectClass
   *
   * @return UrlParameterInterface<object>
   */
  private function urlParameter(string $objectId, string $path, PublicationStatus $status, UrlAccess $access = UrlAccess::Public, ?string $domainId = null, string $objectClass = PageInterface::class): UrlParameterInterface
  {
    $urlParameter = $this->createMock(UrlParameterInterface::class);
    $urlParameter->method('getId')->willReturn("u-{$objectId}");
    $urlParameter->method('getObjectId')->willReturn($objectId);
    $urlParameter->method('getObjectClass')->willReturn($objectClass);
    $urlParameter->method('getPath')->willReturn($path);
    $urlParameter->method('getStatus')->willReturn($status);
    $urlParameter->method('getAccess')->willReturn($access);
    $urlParameter->method('getLanguage')->willReturn('fr');
    $urlParameter->method('getDomainId')->willReturn($domainId);
    $urlParameter->method('getContext')->willReturn($this->urlContext);

    return $urlParameter;
  }

  /**
   * indexed
   *
   * @param string            $objectId
   * @param string            $path
   * @param PublicationStatus $status
   * @param UrlAccess         $access
   *
   * @return IndexedUrl
   */
  private function indexed(string $objectId, string $path, PublicationStatus $status, UrlAccess $access = UrlAccess::Public): IndexedUrl
  {
    return new IndexedUrl("u-{$objectId}", PageInterface::class, $objectId, $this->urlContext, $path, "Name {$objectId}", $status, $access);
  }

  /**
   * index
   *
   * @param list<IndexedUrl> $urls
   *
   * @return UrlIndex<object>
   */
  private function index(array $urls): UrlIndex
  {
    $index = $this->createMock(UrlIndex::class);
    $index->method('all')->willReturn($urls);
    $index->method('findById')->willReturnCallback(static function (string $id) use ($urls): ?IndexedUrl {
      foreach ($urls as $url)
      {
        if ($url->id === $id)
        {
          return $url;
        }
      }

      return null;
    });

    return $index;
  }

  /**
   * redirection
   *
   * @param string $source
   * @param string $destination
   *
   * @return RedirectionInterface<object>
   */
  private function redirection(string $source, string $destination): RedirectionInterface
  {
    $redirection = $this->createMock(RedirectionInterface::class);
    $redirection->method('getUrlSource')->willReturn($source);
    $redirection->method('getUrlDestination')->willReturn($destination);
    $redirection->method('getStatusCode')->willReturn(301);

    return $redirection;
  }

  /**
   * generator
   * The absolute URL of a URL: https://www.austral.test/ and its path.
   *
   * @return UrlGenerator<object>
   */
  private function generator(): UrlGenerator
  {
    $generator = $this->createMock(UrlGenerator::class);
    $generator->method('generate')->willReturnCallback(static fn (object $target): string => 'https://www.austral.test/'.($target instanceof IndexedUrl ? $target->path : ($target instanceof UrlParameterInterface ? $target->getPath() : '')));

    return $generator;
  }

  /**
   * registry
   *
   * @return UrlObjectRegistry<object>
   */
  private function registry(): UrlObjectRegistry
  {
    $registry = $this->createMock(UrlObjectRegistry::class);
    $registry->method('getObjectClass')->willReturn(PageInterface::class);

    return $registry;
  }

  /**
   * contexts
   *
   * @return UrlContextProviderInterface
   */
  private function contexts(): UrlContextProviderInterface
  {
    $provider = $this->createMock(UrlContextProviderInterface::class);
    $provider->method('getCurrentContext')->willReturn($this->urlContext);

    return $provider;
  }

  /**
   * token
   * A token with the right of preview.
   *
   * @return ApiTokenInterface
   */
  private function token(): ApiTokenInterface
  {
    $token = $this->createStub(ApiTokenInterface::class);
    $token->method('isPreview')->willReturn(true);

    return $token;
  }
}
