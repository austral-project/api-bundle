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

namespace Austral\ApiBundle\Tests\Fixtures;

use Austral\AdminBundle\AustralAdminBundle;
use Austral\ApiBundle\AustralApiBundle;
use Austral\ApiBundle\Tests\Fixtures\Entity\ApiToken;
use Austral\ApiBundle\Tests\Fixtures\Resource\ArticleExtension;
use Austral\ApiBundle\Tests\Fixtures\Resource\ArticleResource;
use Austral\ApiBundle\Tests\Fixtures\Resource\ArticleWebhookSubject;
use Austral\ApiBundle\Tests\Fixtures\Resource\ContextResource;
use Austral\ApiBundle\Tests\Fixtures\Security\Group;
use Austral\ApiBundle\Tests\Fixtures\Security\Role;
use Austral\ApiBundle\Tests\Fixtures\Security\User;
use Austral\DesignBundle\AustralDesignBundle;
use Austral\EntityBundle\AustralEntityBundle;
use Austral\EntityFileBundle\AustralEntityFileBundle;
use Austral\EntityTranslateBundle\AustralEntityTranslateBundle;
use Austral\FilterBundle\AustralFilterBundle;
use Austral\FormBundle\AustralFormBundle;
use Austral\HttpBundle\AustralHttpBundle;
use Austral\ListBundle\AustralListBundle;
use Austral\SecurityBundle\AustralSecurityBundle;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use Austral\ToolsBundle\AustralToolsBundle;
use Composer\InstalledVersions;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Psr\Log\LogLevel;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\HttpKernel\Log\Logger;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\TwigComponent\TwigComponentBundle;

/**
 * Austral Api Kernel of the tests.
 *
 * Application of the tests: the API on SQLite in memory with the resources, the normalizer extension and the webhook
 * subject of the application (tagged by the autoconfiguration), the routes imported as the recipe does it (prefix
 * '%austral_api.path%/v1'), the clock frozen (FrozenClock), the calls of the webhooks to a MockHttpClient. With the
 * admin: security-bundle, the admin and its bridge (the module api/tokens), http-bundle (the maintenance). The options
 * of austral_api, the admin, Messenger and the maintenance are given to the constructor.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiKernel extends Kernel
{
  use MicroKernelTrait;

  /**
   * The date of the clock of the tests.
   */
  public const string NOW = '2026-06-01T10:00:00+00:00';

  /**
   * ApiKernel constructor
   *
   * @param string               $environment
   * @param bool                 $debug
   * @param array<string, mixed> $apiConfig   Configuration "austral_api"
   * @param bool                 $admin       With the admin, security-bundle and http-bundle
   * @param bool                 $messenger   With Messenger (a synchronous bus)
   * @param bool                 $maintenance The maintenance of http-bundle enabled (with the admin)
   */
  public function __construct(
    string $environment,
    bool $debug,
    private readonly array $apiConfig = [],
    private readonly bool $admin = false,
    private readonly bool $messenger = false,
    private readonly bool $maintenance = false,
  ) {
    parent::__construct($environment, $debug);
  }

  /**
   * {@inheritDoc}
   */
  public function registerBundles(): iterable
  {
    yield new FrameworkBundle();
    yield new DoctrineBundle();
    yield new AustralToolsBundle();
    yield new AustralEntityBundle();
    if ($this->admin)
    {
      yield new SecurityBundle();
      yield new TwigBundle();
      yield new TwigComponentBundle();
      yield new AustralHttpBundle();
      yield new AustralEntityFileBundle();
      yield new AustralEntityTranslateBundle();
      yield new AustralFormBundle();
      yield new AustralListBundle();
      yield new AustralFilterBundle();
      yield new AustralSecurityBundle();
      yield new AustralDesignBundle();
      yield new AustralAdminBundle();
    }
    yield new AustralApiBundle();
  }

  /**
   * {@inheritDoc}
   */
  public function getProjectDir(): string
  {
    return \dirname(__DIR__, 2);
  }

  /**
   * {@inheritDoc}
   */
  public function getCacheDir(): string
  {
    // One container by configuration; a new one when the services of the bundle or this kernel change
    $root = \dirname(__DIR__, 2);
    $files = array_map(static fn (string $file): string => (string) @file_get_contents($file), [
      ...(glob($root.'/config/*.yaml') ?: []),
      ...(glob($root.'/config/bridge/*.yaml') ?: []),
      ...(glob($root.'/src/Bridge/Admin/*.yaml') ?: []),
      ...(glob($root.'/templates/admin/*.twig') ?: []),
      ...(glob($root.'/translations/*.yaml') ?: []),
      __FILE__,
    ]);

    return sys_get_temp_dir().'/austral-api-tests/'.hash('xxh128', serialize([$this->apiConfig, $this->admin, $this->messenger, $this->maintenance, $files])).'/cache';
  }

  /**
   * {@inheritDoc}
   */
  public function getLogDir(): string
  {
    return sys_get_temp_dir().'/austral-api-tests/logs';
  }

  /**
   * build
   * symfony/form comes with admin-bundle while symfony/twig-bundle may not: TwigBundle then considers the form
   * unavailable and does not define "twig.extension.form". The pass loads the form services of TwigBundle before its
   * ExtensionPass (priority 10) needs them (as the tests of mcp-bundle).
   *
   * {@inheritDoc}
   */
  protected function build(ContainerBuilder $container): void
  {
    $container->addCompilerPass(new class implements CompilerPassInterface {
      /**
       * {@inheritDoc}
       */
      public function process(ContainerBuilder $container): void
      {
        if (!$container->has('form.extension') || $container->has('twig.extension.form') || !class_exists(TwigBundle::class))
        {
          return;
        }
        $configDir = \dirname(new \ReflectionClass(TwigBundle::class)->getFileName() ?: '').'/Resources/config';
        new PhpFileLoader($container, new FileLocator($configDir))->load('form.php');
      }
    }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 20);
  }

  /**
   * {@inheritDoc}
   */
  protected function configureContainer(ContainerBuilder $container, LoaderInterface $loader): void
  {
    $loader->load(function (ContainerBuilder $container): void {
      $framework = [
        'secret' => 'test',
        'test' => true,
        'http_method_override' => false,
        'handle_all_throwables' => true,
        'php_errors' => ['log' => true],
        'default_locale' => 'en',
        'property_access' => true,
        'router' => ['utf8' => true],
        'http_client' => ['enabled' => false],
        'form' => ['enabled' => $this->admin],
        // Always enabled: with symfony/validator installed, the framework needs it for the parameter validator.translation_domain
        'validation' => ['enabled' => true, 'email_validation_mode' => 'html5'],
      ];
      // Messenger: enabled by the framework when it is installed
      $framework['messenger'] = ['enabled' => $this->messenger];
      if ($this->admin)
      {
        $framework += [
          'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
          'csrf_protection' => true,
          'translator' => ['default_path' => '%kernel.project_dir%/translations', 'fallbacks' => ['en']],
          'assets' => true,
        ];
      }
      $container->loadFromExtension('framework', $framework);
      $container->loadFromExtension('doctrine', [
        'dbal' => ['driver' => 'pdo_sqlite', 'memory' => true],
        'orm' => self::nativeLazyObjects() + [
          'mappings' => [
            'Api' => ['type' => 'attribute', 'dir' => __DIR__.'/Entity', 'prefix' => 'Austral\ApiBundle\Tests\Fixtures\Entity', 'is_bundle' => false],
          ] + ($this->admin ? ['Security' => ['type' => 'attribute', 'dir' => __DIR__.'/Security', 'prefix' => 'Austral\ApiBundle\Tests\Fixtures\Security', 'is_bundle' => false]] : []),
        ],
      ]);
      $container->loadFromExtension('austral_api', $this->apiConfig + ['entities' => ['token' => ApiToken::class]]);
      if ($this->admin)
      {
        $this->configureAdmin($container);
      }

      // The resource, the extension and the webhook subject of the application: tagged by the autoconfiguration
      foreach ([ArticleResource::class, ContextResource::class, ArticleExtension::class, ArticleWebhookSubject::class] as $class)
      {
        $container->register($class, $class)->setAutowired(true)->setAutoconfigured(true);
      }
      $container->register('clock', FrozenClock::class)->setArguments([self::NOW])->setPublic(true);
      // The calls of the webhooks: answered by the test (MockHttpClient::setResponseFactory())
      $container->register('http_client', MockHttpClient::class)->setPublic(true);
      // The critical errors only on the output of the tests
      $container->register('logger', Logger::class)->setArguments([LogLevel::CRITICAL, 'php://stderr']);
    });
  }

  /**
   * {@inheritDoc}
   */
  protected function configureRoutes(RoutingConfigurator $routes): void
  {
    if ($this->admin)
    {
      $routes->import('.', 'austral_admin');
    }
    // As config/routes/austral_api.yaml of the recipe
    $routes->import(\dirname(__DIR__, 2).'/config/routes.yaml')->prefix('%austral_api.path%/v1');
  }

  /**
   * configureAdmin
   * Security-bundle, the admin and the maintenance of http-bundle.
   *
   * @param ContainerBuilder $container
   *
   * @return void
   */
  private function configureAdmin(ContainerBuilder $container): void
  {
    $container->loadFromExtension('twig', ['strict_variables' => true]);
    $container->loadFromExtension('twig_component', ['anonymous_template_directory' => 'components/']);
    $container->loadFromExtension('austral_security', [
      'entities' => ['user' => User::class, 'role' => Role::class, 'group' => Group::class],
    ]);
    $container->loadFromExtension('austral_admin', ['build' => __DIR__.'/build/entrypoints.json']);
    $container->loadFromExtension('austral_http', ['maintenance' => ['enabled' => $this->maintenance]]);
    $container->loadFromExtension('security', [
      'role_hierarchy' => ['ROLE_ROOT' => ['ROLE_ADMIN_ACCESS', 'ROLE_USER_ACCESS']],
      'password_hashers' => [UserInterface::class => 'plaintext'],
      'providers' => ['austral_security_user' => ['id' => 'austral.security.user_provider']],
      'firewalls' => [
        'austral_admin' => [
          'pattern' => '^%austral_admin.path%',
          'host' => '%austral_admin.host%',
          'lazy' => true,
          'provider' => 'austral_security_user',
          'form_login' => ['login_path' => 'austral_admin_security_login', 'check_path' => 'austral_admin_security_login'],
        ],
      ],
      'access_control' => [
        ['path' => '^%austral_admin.path%/(login|logout|password)', 'host' => '%austral_admin.host%', 'roles' => 'PUBLIC_ACCESS'],
        ['path' => '^%austral_admin.path%', 'host' => '%austral_admin.host%', 'roles' => 'ROLE_ADMIN_ACCESS'],
      ],
    ]);
  }

  /**
   * nativeLazyObjects
   * Native lazy objects: an option of DoctrineBundle 2.x, always on (option deprecated) from 3.1.
   *
   * @return array<string, bool>
   */
  public static function nativeLazyObjects(): array
  {
    $version = InstalledVersions::getVersion('doctrine/doctrine-bundle') ?? '0';

    return version_compare($version, '3.1', '>=') ? [] : ['enable_native_lazy_objects' => true];
  }
}
