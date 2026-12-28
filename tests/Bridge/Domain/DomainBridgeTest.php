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

namespace Austral\ApiBundle\Tests\Bridge\Domain;

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\AdminBundle\Module\Module;
use Austral\AdminBundle\Module\ModuleDefinition;
use Austral\AdminBundle\Security\ModuleAccess;
use Austral\ApiBundle\Bridge\Domain\DomainContextInitializer;
use Austral\ApiBundle\Bridge\Domain\DomainFormListener;
use Austral\ApiBundle\Bridge\Domain\DomainsResource;
use Austral\ApiBundle\Bridge\Domain\DomainWebhookTargetProvider;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Webhook\WebhookTarget;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\FormBundle\Mapper\FormMapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The bridge with domain-bundle: the resource "domains", the domain and the language of a request (?domain=,
 * ?language=), the webhook of each domain and its fields in the form of a domain.
 */
#[CoversClass(DomainsResource::class)]
#[CoversClass(DomainContextInitializer::class)]
#[CoversClass(DomainWebhookTargetProvider::class)]
#[CoversClass(DomainFormListener::class)]
final class DomainBridgeTest extends TestCase
{
  /**
   * @var array<string, array<array-key, mixed>> The configuration keys of the domains by id, the languages applied
   */
  private array $configs = [];

  public function testTheResourceOfTheDomains(): void
  {
    [$austral, $docs, $english] = $this->domains();
    $redirect = $this->domain('redirect', 'Old', false, false, null, null, true);
    $redirect->method('getDomain')->willReturn('old.austral.test');
    $management = $this->management([$austral, $docs, $english, $redirect]);
    $resource = new DomainsResource($management);
    $context = new ApiContext(Request::create('/api/v1/domains'));

    $domains = $resource->collection($context);

    self::assertIsArray($domains);
    self::assertSame(['austral', 'docs', 'docs-en'], array_column($domains, 'id'), 'Without the redirections.');
    self::assertSame([
      'id' => 'docs-en',
      'keyname' => 'docs-en',
      'name' => 'Austral Docs (English)',
      'host' => 'en.austral-docs.test',
      'url' => 'https://en.austral-docs.test',
      'language' => 'en',
      'isMaster' => false,
      'isLanguage' => true,
      'master' => 'docs',
      'onePage' => false,
    ], $domains[2]);
    self::assertSame('www.austral-docs.test', $resource->item($context, 'docs')['host'] ?? null);
    self::assertNull($resource->item($context, 'unknown'));
    self::assertNull($resource->item($context, 'redirect'));
  }

  public function testTheDomainAndTheLanguageOfTheRequest(): void
  {
    [, $docs] = $this->domains();
    $management = $this->createMock(DomainsManagement::class);
    $management->method('getDomainById')->willReturnCallback(static fn (?string $id): ?DomainInterface => 'docs' === $id ? $docs : null);
    $management->expects(self::once())->method('setCurrentDomain')->with($docs);
    $management->expects(self::exactly(2))->method('applyRequestLanguage')->willReturnCallback(function (?string $language) use ($management): DomainsManagement {
      $this->configs['languages'][] = $language;

      return $management;
    });
    $initializer = new DomainContextInitializer($management);

    $initializer->initialize(ApiContext::fromRequest(Request::create('/api/v1/pages', 'GET', ['domain' => 'docs', 'language' => 'en'])));
    $initializer->initialize(ApiContext::fromRequest(Request::create('/api/v1/pages')));

    self::assertSame(['en', null], $this->configs['languages'], 'The language of the domain when none is asked.');

    $this->expectException(NotFoundHttpException::class);
    $initializer->initialize(ApiContext::fromRequest(Request::create('/api/v1/pages', 'GET', ['domain' => 'unknown'])));
  }

  public function testTheWebhookOfTheDomains(): void
  {
    [$austral, $docs, $english] = $this->domains();
    $this->configs['austral'] = [DomainWebhookTargetProvider::KEY_URL => 'https://www.austral.test/api/revalidate', DomainWebhookTargetProvider::KEY_SECRET => 'secret-austral'];
    $this->configs['docs'] = [DomainWebhookTargetProvider::KEY_URL => ' https://www.austral-docs.test/api/revalidate '];
    $management = $this->management([$austral, $docs, $english]);
    $provider = new DomainWebhookTargetProvider($management);

    self::assertEquals([new WebhookTarget('https://www.austral.test/api/revalidate', 'secret-austral')], $provider->getTargets('austral'));
    self::assertEquals([new WebhookTarget('https://www.austral-docs.test/api/revalidate')], $provider->getTargets('docs-en'), 'A domain of a language: the webhook of its master domain.');
    self::assertCount(2, [...$provider->getTargets(null)], 'Every site.');
    self::assertSame([], $provider->getTargets('unknown'));
  }

  public function testTheFieldsOfTheFormOfADomain(): void
  {
    [$austral, , $english] = $this->domains();
    $mapper = new FormMapper('domain', null, $austral);
    $module = new Module(ModuleDefinition::fromArray(['key' => 'domain', 'path' => 'domain']), new ModuleAccess($this->createStub(AuthorizationCheckerInterface::class)));

    new DomainFormListener()->formConfigure(new FormAdminEvent($module, Request::create('/'), $mapper, $austral, false));

    $url = $mapper->getField(DomainFormListener::FIELD_URL);
    $secret = $mapper->getField(DomainFormListener::FIELD_SECRET);
    self::assertNotNull($url);
    self::assertNotNull($secret);
    $setUrl = $url->getOption('setter');
    $setSecret = $secret->getOption('setter');
    self::assertIsCallable($setUrl);
    self::assertIsCallable($setSecret);
    $setUrl($austral, ' https://www.austral.test/api/revalidate ');
    $setSecret($austral, '');
    $setUrl($english, 'https://en.austral-docs.test/api/revalidate');

    self::assertSame('https://www.austral.test/api/revalidate', $this->configs['austral'][DomainWebhookTargetProvider::KEY_URL]);
    self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $this->configs['austral'][DomainWebhookTargetProvider::KEY_SECRET], 'Generated when it is empty.');
    self::assertArrayNotHasKey('docs-en', $this->configs, 'Never saved for a domain of a language.');
    $getUrl = $url->getOption('getter');
    self::assertIsCallable($getUrl);
    self::assertSame('https://www.austral.test/api/revalidate', $getUrl($austral));

    $other = new FormMapper('other');
    new DomainFormListener()->formConfigure(new FormAdminEvent($module, Request::create('/'), $other, new \stdClass(), false));
    self::assertFalse($other->hasField(DomainFormListener::FIELD_URL), 'Only the form of a domain.');
  }

  /**
   * domains
   * The sites Austral and Austral Docs, and the domain of the English language of Austral Docs.
   *
   * @return array{0: DomainInterface<object>&MockObject, 1: DomainInterface<object>&MockObject, 2: DomainInterface<object>&MockObject}
   */
  private function domains(): array
  {
    $austral = $this->domain('austral', 'Austral', true, false, 'fr');
    $austral->method('getDomain')->willReturn('www.austral.test');
    $docs = $this->domain('docs', 'Austral Docs', false, false, 'fr');
    $docs->method('getDomain')->willReturn('www.austral-docs.test');
    $english = $this->domain('docs-en', 'Austral Docs (English)', false, true, 'en', $docs);
    $english->method('getDomain')->willReturn('en.austral-docs.test');

    return [$austral, $docs, $english];
  }

  /**
   * domain
   *
   * @param string                       $id
   * @param string                       $name
   * @param bool                         $master
   * @param bool                         $language
   * @param string|null                  $code
   * @param DomainInterface<object>|null $site
   * @param bool                         $redirect
   *
   * @return DomainInterface<object>&MockObject
   */
  private function domain(string $id, string $name, bool $master, bool $language, ?string $code, ?DomainInterface $site = null, bool $redirect = false): DomainInterface
  {
    $domain = $this->createMock(DomainInterface::class);
    $domain->method('getId')->willReturn($id);
    $domain->method('getKeyname')->willReturn($id);
    $domain->method('getName')->willReturn($name);
    $domain->method('getScheme')->willReturn('https');
    $domain->method('getLanguage')->willReturn($code);
    $domain->method('getIsMaster')->willReturn($master);
    $domain->method('getIsTranslate')->willReturn($language);
    $domain->method('getIsRedirect')->willReturn($redirect);
    $domain->method('getIsVirtual')->willReturn(false);
    $domain->method('getIsEnabled')->willReturn(true);
    $domain->method('getOnePage')->willReturn(false);
    $domain->method('getMaster')->willReturn($site);
    $domain->method('getConfigKey')->willReturnCallback(fn (string $key, mixed $default = null): mixed => $this->configs[$id][$key] ?? $default);
    $domain->method('setConfigKey')->willReturnCallback(function (string $key, mixed $value = null) use ($id, $domain): DomainInterface {
      $this->configs[$id][$key] = $value;

      return $domain;
    });

    return $domain;
  }

  /**
   * management
   *
   * @param list<DomainInterface<object>> $domains
   *
   * @return DomainsManagement<object>&MockObject
   */
  private function management(array $domains): DomainsManagement
  {
    $management = $this->createMock(DomainsManagement::class);
    // As DomainsManagement: the domains by id
    $byId = [];
    foreach ($domains as $domain)
    {
      $byId[$domain->getId()] = $domain;
    }
    $management->method('getDomainsWithoutVirtual')->willReturn($byId);
    $management->method('getDomainById')->willReturnCallback(static function (?string $id) use ($domains): ?DomainInterface {
      foreach ($domains as $domain)
      {
        if ($domain->getId() === $id)
        {
          return $domain;
        }
      }

      return null;
    });

    return $management;
  }
}
