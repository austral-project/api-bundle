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

use Austral\ApiBundle\Command\TokenCreateCommand;
use Austral\ApiBundle\Command\TokenListCommand;
use Austral\ApiBundle\Command\TokenRevokeCommand;
use Austral\ApiBundle\Context\ApiContextInitializerInterface;
use Austral\ApiBundle\Controller\ApiController;
use Austral\ApiBundle\DependencyInjection\AustralApiExtension;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\Listener\ApiHttpListener;
use Austral\ApiBundle\Listener\WebhookDoctrineListener;
use Austral\ApiBundle\Normalizer\ApiNormalizer;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\ApiBundle\Resource\ApiResourceRegistry;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use Austral\ApiBundle\Tests\Fixtures\Entity\ApiToken;
use Austral\ApiBundle\Webhook\Message\WebhookMessage;
use Austral\ApiBundle\Webhook\Message\WebhookMessageHandler;
use Austral\ApiBundle\Webhook\WebhookDispatcher;
use Austral\ApiBundle\Webhook\WebhookRelayInterface;
use Austral\ApiBundle\Webhook\WebhookSubjectInterface;
use Austral\ApiBundle\Webhook\WebhookTargetProviderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\CommandLoader\CommandLoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

/**
 * The container of the bundle without any bridge: each service is built, only the controller and the alias of the
 * normalizer are public, the services are explicit, the tags and the automatic configuration of the interfaces of the
 * application.
 */
final class ContainerTest extends ApiTestCase
{
  /**
   * {@inheritDoc}
   */
  public static function withMessenger(): bool
  {
    // The handler of the messages of the webhooks is kept with Messenger only
    return true;
  }

  /**
   * services
   * Services declared by config/services.yaml (the aliases aside).
   *
   * @return iterable<string, array{string}>
   */
  public static function services(): iterable
  {
    foreach (array_keys(self::declaredServices()) as $id)
    {
      yield $id => [$id];
    }
  }

  #[DataProvider('services')]
  public function testEachServiceIsBuilt(string $id): void
  {
    $container = static::getContainer();

    self::assertTrue($container->has($id), "The service {$id} is not in the container.");
    /** @var class-string $class */
    $class = self::extension()->getDefinition($id)->getClass() ?? $id;
    self::assertInstanceOf($class, $container->get($id));
  }

  public function testThePublicServices(): void
  {
    $container = self::$kernel?->getContainer();
    self::assertNotNull($container);

    self::assertInstanceOf(ApiNormalizer::class, $container->get('austral.api.normalizer'));
    self::assertTrue($container->has(ApiController::class), 'The controller resolver reads it.');
    foreach (array_keys(self::declaredServices()) as $id)
    {
      if (ApiController::class !== $id)
      {
        self::assertFalse($container->has($id), "The service {$id} is public.");
      }
    }
  }

  public function testTheServicesAreExplicit(): void
  {
    $container = self::extension();

    foreach (self::declaredServices() as $id => $definition)
    {
      self::assertFalse($definition->isAutowired(), "The service {$id} is autowired.");
      self::assertFalse($definition->isAutoconfigured(), "The service {$id} is autoconfigured.");
    }
    self::assertTrue($container->getAlias('austral.api.normalizer')->isPublic());
  }

  public function testTheTags(): void
  {
    $container = self::extension();

    self::assertSame([['command' => 'austral:api:token:create']], $container->getDefinition(TokenCreateCommand::class)->getTag('console.command'));
    self::assertSame([['command' => 'austral:api:token:list']], $container->getDefinition(TokenListCommand::class)->getTag('console.command'));
    self::assertSame([['command' => 'austral:api:token:revoke']], $container->getDefinition(TokenRevokeCommand::class)->getTag('console.command'));
    self::assertSame(
      [['event' => 'kernel.request', 'method' => 'onRequest', 'priority' => ApiHttpListener::PRIORITY_REQUEST], ['event' => 'kernel.exception', 'method' => 'onException', 'priority' => -64], ['event' => 'kernel.response', 'method' => 'onResponse', 'priority' => -16]],
      $container->getDefinition(ApiHttpListener::class)->getTag('kernel.event_listener'),
      'Before the maintenance of http-bundle (35).',
    );
    self::assertSame(['postPersist', 'postUpdate', 'preRemove', 'postFlush'], array_column($container->getDefinition(WebhookDoctrineListener::class)->getTag('doctrine.event_listener'), 'event'));
    self::assertSame([['handles' => WebhookMessage::class]], $container->getDefinition(WebhookMessageHandler::class)->getTag('messenger.message_handler'));
    self::assertSame([['method' => 'reset']], $container->getDefinition(WebhookDispatcher::class)->getTag('kernel.reset'));
    self::assertSame([['method' => 'reset']], $container->getDefinition(WebhookDoctrineListener::class)->getTag('kernel.reset'));
    self::assertSame([['event' => 'kernel.terminate', 'method' => 'sendPending'], ['event' => 'console.terminate', 'method' => 'sendPending']], $container->getDefinition(WebhookDispatcher::class)->getTag('kernel.event_listener'));
  }

  public function testTheInterfacesOfTheApplicationAreTagged(): void
  {
    $instanceof = self::extension()->getAutoconfiguredInstanceof();

    foreach ([
      ApiResourceInterface::class => AustralApiExtension::TAG_RESOURCE,
      ApiContextInitializerInterface::class => AustralApiExtension::TAG_CONTEXT_INITIALIZER,
      ApiNormalizerExtensionInterface::class => AustralApiExtension::TAG_NORMALIZER_EXTENSION,
      WebhookSubjectInterface::class => AustralApiExtension::TAG_WEBHOOK_SUBJECT,
      WebhookRelayInterface::class => AustralApiExtension::TAG_WEBHOOK_RELAY,
      WebhookTargetProviderInterface::class => AustralApiExtension::TAG_WEBHOOK_TARGET_PROVIDER,
    ] as $interface => $tag)
    {
      self::assertArrayHasKey($interface, $instanceof);
      self::assertSame([$tag => [[]]], $instanceof[$interface]->getTags());
    }
    self::assertSame(['articles', 'context'], array_keys($this->service(ApiResourceRegistry::class)->all()), 'The resources of the application.');
  }

  public function testTheCommandsAreInTheConsole(): void
  {
    $application = new Application();
    $commands = static::getContainer()->get('console.command_loader');
    self::assertInstanceOf(CommandLoaderInterface::class, $commands);
    $application->setCommandLoader($commands);

    foreach (['austral:api:token:create', 'austral:api:token:list', 'austral:api:token:revoke'] as $name)
    {
      self::assertTrue($application->has($name), "No command {$name}.");
    }
  }

  public function testTheParameters(): void
  {
    $container = static::getContainer();

    self::assertSame('/api', $container->getParameter(AustralApiExtension::PARAMETER_PATH));
    self::assertSame(ApiToken::class, $container->getParameter('austral.entity.api_token.class'));
    self::assertSame(['https://www.austral.test'], $container->getParameter('austral_api.cors.origins'));
    self::assertSame(ApiToken::class, $this->doctrine()->getClassMetadata(ApiTokenInterface::class)->getName(), 'The interface of the tokens is resolved.');
  }

  /**
   * declaredServices
   * Services declared by config/services.yaml (the aliases aside), by id.
   *
   * @return array<string, Definition>
   */
  public static function declaredServices(): array
  {
    $definitions = self::extension()->getDefinitions();
    unset($definitions['service_container']);

    return $definitions;
  }

  /**
   * extension
   * The services of the bundle as its extension loads them, before the compilation, without bridge.
   *
   * @return ContainerBuilder
   */
  public static function extension(): ContainerBuilder
  {
    $container = new ContainerBuilder();
    $container->setParameter('kernel.bundles', []);
    new AustralApiExtension()->load([], $container);

    return $container;
  }
}
