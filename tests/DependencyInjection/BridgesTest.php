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

namespace Austral\ApiBundle\Tests\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AustralAdminExtension;
use Austral\ApiBundle\Bridge\Admin\ApiExplorer;
use Austral\ApiBundle\Bridge\Admin\ApiExplorerAdmin;
use Austral\ApiBundle\Bridge\Admin\ApiExplorerScope;
use Austral\ApiBundle\Bridge\Admin\ApiTokenAdmin;
use Austral\ApiBundle\Bridge\Admin\Listener\NoStoreListener;
use Austral\ApiBundle\Bridge\ContentBlock\BlocksNormalizerExtension;
use Austral\ApiBundle\Bridge\Domain\DomainContextInitializer;
use Austral\ApiBundle\Bridge\Domain\DomainFormListener;
use Austral\ApiBundle\Bridge\Domain\DomainsResource;
use Austral\ApiBundle\Bridge\Domain\DomainWebhookTargetProvider;
use Austral\ApiBundle\Bridge\EntityFile\ImageNormalizer;
use Austral\ApiBundle\Bridge\EntityFile\ImagesNormalizerExtension;
use Austral\ApiBundle\Bridge\Http\LanguageContextInitializer;
use Austral\ApiBundle\Bridge\Seo\RedirectionNormalizer;
use Austral\ApiBundle\Bridge\Seo\RedirectionsResource;
use Austral\ApiBundle\Bridge\Seo\SeoNormalizerExtension;
use Austral\ApiBundle\Bridge\Website\ConfigFormListener;
use Austral\ApiBundle\Bridge\Website\ConfigResource;
use Austral\ApiBundle\Bridge\Website\PagesResource;
use Austral\ApiBundle\Bridge\Website\PageVisibility;
use Austral\ApiBundle\Bridge\Website\PageWebhookSubject;
use Austral\ApiBundle\Bridge\Website\TreeResource;
use Austral\ApiBundle\DependencyInjection\AustralApiExtension;
use Austral\ContentBlockBundle\DependencyInjection\AustralContentBlockExtension;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The bridges: the services of a bridge are loaded only when its bundles are enabled, with their tags; the module of
 * the tokens, the channel of the blocks and the interface of the tokens are added before the configuration of the
 * application.
 */
#[CoversClass(AustralApiExtension::class)]
final class BridgesTest extends TestCase
{
  /**
   * Services of each bridge, with their tag (null without tag).
   *
   * @var array<string, array<class-string|string, string|null>>
   */
  private const array SERVICES = [
    'admin' => [ApiTokenAdmin::class => 'austral.admin', ApiExplorer::class => null, ApiExplorerScope::class => null, ApiExplorerAdmin::class => 'austral.admin', NoStoreListener::class => 'kernel.event_listener'],
    'http' => [LanguageContextInitializer::class => AustralApiExtension::TAG_CONTEXT_INITIALIZER],
    'website' => [
      PageVisibility::class => null,
      PagesResource::class => AustralApiExtension::TAG_RESOURCE,
      TreeResource::class => AustralApiExtension::TAG_RESOURCE,
      ConfigResource::class => AustralApiExtension::TAG_RESOURCE,
      PageWebhookSubject::class => AustralApiExtension::TAG_WEBHOOK_SUBJECT,
    ],
    'website_admin' => [ConfigFormListener::class => 'kernel.event_listener'],
    'content_block' => [BlocksNormalizerExtension::class => AustralApiExtension::TAG_NORMALIZER_EXTENSION],
    'seo' => [
      RedirectionNormalizer::class => null,
      RedirectionsResource::class => AustralApiExtension::TAG_RESOURCE,
      SeoNormalizerExtension::class => AustralApiExtension::TAG_NORMALIZER_EXTENSION,
    ],
    'entity_file' => [ImageNormalizer::class => null, ImagesNormalizerExtension::class => AustralApiExtension::TAG_NORMALIZER_EXTENSION],
    'domain' => [
      DomainsResource::class => AustralApiExtension::TAG_RESOURCE,
      DomainContextInitializer::class => AustralApiExtension::TAG_CONTEXT_INITIALIZER,
      DomainWebhookTargetProvider::class => AustralApiExtension::TAG_WEBHOOK_TARGET_PROVIDER,
    ],
    'domain_admin' => [DomainFormListener::class => 'kernel.event_listener'],
  ];

  /**
   * bridges
   *
   * @return iterable<string, array{string}>
   */
  public static function bridges(): iterable
  {
    foreach (array_keys(self::SERVICES) as $bridge)
    {
      yield $bridge => [$bridge];
    }
  }

  #[DataProvider('bridges')]
  public function testABridgeIsLoadedWithItsBundles(string $bridge): void
  {
    $container = self::load(AustralApiExtension::BRIDGES[$bridge]);

    foreach (self::SERVICES[$bridge] as $id => $tag)
    {
      self::assertTrue($container->hasDefinition($id), "No service {$id}.");
      $definition = $container->getDefinition($id);
      self::assertTrue(class_exists($definition->getClass() ?? $id), "No class {$id}.");
      self::assertFalse($definition->isPublic() || $definition->isAutowired() || $definition->isAutoconfigured(), "The service {$id} is not explicit.");
      if (null !== $tag)
      {
        self::assertTrue($definition->hasTag($tag), "The service {$id} has no tag {$tag}.");
      }
    }
  }

  #[DataProvider('bridges')]
  public function testABridgeIsNotLoadedWithoutItsBundles(string $bridge): void
  {
    $bundles = AustralApiExtension::BRIDGES[$bridge];
    $container = self::load(\array_slice($bundles, 0, -1));

    foreach (array_keys(self::SERVICES[$bridge]) as $id)
    {
      self::assertFalse($container->hasDefinition($id), "The service {$id} is loaded without {$bundles[\count($bundles) - 1]}.");
    }
  }

  public function testThePriorityOfTheInitializers(): void
  {
    $container = self::load(['AustralDomainBundle', 'AustralHttpBundle']);

    self::assertSame([['priority' => 100]], $container->getDefinition(DomainContextInitializer::class)->getTag(AustralApiExtension::TAG_CONTEXT_INITIALIZER), 'The domain first.');
    self::assertSame([['priority' => 0]], $container->getDefinition(LanguageContextInitializer::class)->getTag(AustralApiExtension::TAG_CONTEXT_INITIALIZER));
    self::assertTrue(self::load(['AustralEntityFileBundle'])->getAlias('austral.api.image_normalizer')->isPublic());
  }

  public function testTheConfigurationAddedBeforeTheApplication(): void
  {
    $container = new ContainerBuilder();
    $container->registerExtension(new AustralAdminExtension());
    $container->registerExtension(new AustralContentBlockExtension());
    $container->registerExtension(new AustralApiExtension());
    $container->loadFromExtension('austral_api', ['path' => '/headless', 'content_block' => ['channel' => 'front']]);

    new AustralApiExtension()->prepend($container);

    self::assertSame('/headless', $container->getParameter(AustralApiExtension::PARAMETER_PATH));
    self::assertSame([['channels' => ['front' => ['format' => 'json', 'label' => 'content_block.channels.api']]]], $container->getExtensionConfig('austral_content_block'));
    $admin = $container->getExtensionConfig('austral_admin');
    self::assertSame('Austral\\ApiBundle\\Bridge\\Admin\\ApiTokenAdmin', $admin[0]['modules']['api']['children']['tokens']['class'] ?? null);
    self::assertSame(['index' => 'index', 'generate' => 'generate', 'revoke' => 'revoke'], $admin[0]['modules']['api']['children']['tokens']['actions'] ?? null);
  }

  /**
   * load
   * The services of the extension with these bundles enabled.
   *
   * @param list<string> $bundles Names of kernel.bundles
   *
   * @return ContainerBuilder
   */
  public static function load(array $bundles): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', array_fill_keys($bundles, 'class'));
    new AustralApiExtension()->load([], $container);

    return $container;
  }
}
