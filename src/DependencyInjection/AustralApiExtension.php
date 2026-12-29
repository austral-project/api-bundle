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

namespace Austral\ApiBundle\DependencyInjection;

use Austral\AdminBundle\DependencyInjection\AdminModulesPrepender;
use Austral\ApiBundle\Context\ApiContextInitializerInterface;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\ApiBundle\Webhook\WebhookRelayInterface;
use Austral\ApiBundle\Webhook\WebhookSubjectInterface;
use Austral\ApiBundle\Webhook\WebhookTargetProviderInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

/**
 * Austral Api Extension.
 *
 * The services of the API (config/services.yaml) and of its bridges (config/bridge/<bundle>.yaml), each one loaded when
 * its bundle is enabled: admin (the modules of the tokens and of the explorer), http (the language), website (pages, tree, config, webhook of
 * the pages), website_admin (the visibility of a variable in its form), content_block (the blocks), seo (the SEO, the redirections), entity_file (the images), domain (the
 * domains, the domain of the request, the webhook of the domains) and domain_admin (the webhook in the form of a
 * domain).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralApiExtension extends Extension implements PrependExtensionInterface
{
  /**
   * Parameter of the path of the API (austral_api.path), used by the routes of the recipe (prefix
   * '%austral_api.path%/v1').
   */
  public const string PARAMETER_PATH = 'austral_api.path';

  /**
   * Tag of the resources (ApiResourceInterface).
   */
  public const string TAG_RESOURCE = 'austral_api.resource';

  /**
   * Tag of the context initializers (ApiContextInitializerInterface).
   */
  public const string TAG_CONTEXT_INITIALIZER = 'austral_api.context_initializer';

  /**
   * Tag of the normalizer extensions (ApiNormalizerExtensionInterface).
   */
  public const string TAG_NORMALIZER_EXTENSION = 'austral_api.normalizer_extension';

  /**
   * Tag of the subjects of the webhooks (WebhookSubjectInterface).
   */
  public const string TAG_WEBHOOK_SUBJECT = 'austral_api.webhook_subject';

  /**
   * Tag of the relays of the webhooks (WebhookRelayInterface).
   */
  public const string TAG_WEBHOOK_RELAY = 'austral_api.webhook_relay';

  /**
   * Tag of the providers of targets of the webhooks (WebhookTargetProviderInterface).
   */
  public const string TAG_WEBHOOK_TARGET_PROVIDER = 'austral_api.webhook_target_provider';

  /**
   * The bridges: file of config/bridge => bundles of kernel.bundles that must be enabled.
   *
   * @var array<string, list<string>>
   */
  public const array BRIDGES = [
    'admin' => ['AustralAdminBundle'],
    'http' => ['AustralHttpBundle'],
    'website' => ['AustralWebsiteBundle', 'AustralSeoBundle'],
    'website_admin' => ['AustralWebsiteBundle', 'AustralSeoBundle', 'AustralAdminBundle', 'AustralFormBundle'],
    'content_block' => ['AustralContentBlockBundle'],
    'seo' => ['AustralSeoBundle'],
    'entity_file' => ['AustralEntityFileBundle'],
    'domain' => ['AustralDomainBundle'],
    'domain_admin' => ['AustralDomainBundle', 'AustralAdminBundle', 'AustralFormBundle'],
  ];

  /**
   * {@inheritDoc}
   */
  public function prepend(ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $container->getParameterBag()->resolveValue($container->getExtensionConfig($this->getAlias())));
    // Set before the other extensions are loaded: the routes of the recipe use it (prefix '%austral_api.path%/v1')
    $container->setParameter(self::PARAMETER_PATH, $config['path']);
    // The modules of the explorer and of the tokens in the admin (Bridge/Admin), added before the configuration of the application
    if (class_exists(AdminModulesPrepender::class))
    {
      AdminModulesPrepender::prepend($container, \dirname(__DIR__).'/Bridge/Admin/austral_admin.yaml');
    }
    // The channel of the blocks of the API, in format json, before the configuration of the application
    if ($container->hasExtension('austral_content_block'))
    {
      $container->prependExtensionConfig('austral_content_block', [
        'channels' => [$config['content_block']['channel'] => ['format' => 'json', 'label' => 'content_block.channels.api']],
      ]);
    }
    // The interface of the tokens is resolved before the configuration of the application
    if ($container->hasExtension('doctrine'))
    {
      $container->prependExtensionConfig('doctrine', [
        'orm' => ['resolve_target_entities' => [ApiTokenInterface::class => $config['entities']['token']]],
      ]);
    }
  }

  /**
   * load
   *
   * @param array<array-key, mixed> $configs
   * @param ContainerBuilder        $container
   *
   * @return void
   */
  public function load(array $configs, ContainerBuilder $container): void
  {
    $config = $this->processConfiguration(new Configuration(), $configs);
    $container->setParameter(self::PARAMETER_PATH, $config['path']);
    $container->setParameter('austral_api.access', $config['access']);
    $container->setParameter('austral_api.cors.origins', array_values($config['cors']['origins']));
    $container->setParameter('austral_api.cache.max_age', $config['cache']['max_age']);
    $container->setParameter('austral_api.cache.shared_max_age', $config['cache']['shared_max_age']);
    $container->setParameter('austral_api.webhook.url', $config['webhook']['url']);
    $container->setParameter('austral_api.webhook.secret', $config['webhook']['secret']);
    $container->setParameter('austral_api.webhook.timeout', $config['webhook']['timeout']);
    $container->setParameter('austral_api.content_block.channel', $config['content_block']['channel']);
    $container->setParameter('austral.entity.api_token.class', $config['entities']['token']);

    $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2).'/config'));
    $loader->load('services.yaml');
    foreach (self::BRIDGES as $bridge => $bundles)
    {
      if ($this->areBundlesEnabled($container, $bundles))
      {
        $loader->load("bridge/{$bridge}.yaml");
      }
    }

    // The only automatic configuration: the classes of the application implementing the interfaces of the bundle
    $container->registerForAutoconfiguration(ApiResourceInterface::class)->addTag(self::TAG_RESOURCE);
    $container->registerForAutoconfiguration(ApiContextInitializerInterface::class)->addTag(self::TAG_CONTEXT_INITIALIZER);
    $container->registerForAutoconfiguration(ApiNormalizerExtensionInterface::class)->addTag(self::TAG_NORMALIZER_EXTENSION);
    $container->registerForAutoconfiguration(WebhookSubjectInterface::class)->addTag(self::TAG_WEBHOOK_SUBJECT);
    $container->registerForAutoconfiguration(WebhookRelayInterface::class)->addTag(self::TAG_WEBHOOK_RELAY);
    $container->registerForAutoconfiguration(WebhookTargetProviderInterface::class)->addTag(self::TAG_WEBHOOK_TARGET_PROVIDER);
  }

  /**
   * {@inheritDoc}
   */
  public function getNamespace(): string
  {
    return 'https://austral.dev/schema/dic/austral_api';
  }

  /**
   * areBundlesEnabled
   *
   * @param ContainerBuilder $container
   * @param list<string>     $names     Names of the bundles in kernel.bundles
   *
   * @return bool
   */
  private function areBundlesEnabled(ContainerBuilder $container, array $names): bool
  {
    $bundles = $container->hasParameter('kernel.bundles') ? $container->getParameter('kernel.bundles') : [];
    foreach ($names as $name)
    {
      if (!\is_array($bundles) || !isset($bundles[$name]))
      {
        return false;
      }
    }

    return true;
  }
}
