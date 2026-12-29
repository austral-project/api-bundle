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

namespace Austral\ApiBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Module\ContentLanguages;
use Austral\ApiBundle\Bridge\Admin\ApiExplorerScope;
use Austral\ApiBundle\Context\ApiContext;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Scope\DomainScopeInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Context\UrlContextScopeInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The explorer of the API reads only the sites of the user: the domain of domain-bundle, the URL context of seo-bundle,
 * the ones by default included.
 */
#[CoversClass(ApiExplorerScope::class)]
final class ApiExplorerScopeTest extends TestCase
{
  public function testTheSitesOfTheUser(): void
  {
    foreach ([[null, 'docs', true], [['austral'], 'austral', true], [['austral'], 'docs', false], [[], 'austral', false]] as [$ids, $current, $allowed])
    {
      $domain = $this->createStub(DomainInterface::class);
      $domain->method('getId')->willReturn($current);
      $domains = $this->createStub(DomainsManagement::class);
      $domains->method('getCurrentDomain')->willReturn($domain);
      $domainScope = $this->createStub(DomainScopeInterface::class);
      $domainScope->method('domainIds')->willReturn($ids);
      $scope = new ApiExplorerScope(new ContentLanguages([]), $this->httpRequest(), domainsManagement: $domains, domainScope: $domainScope);

      self::assertSame($allowed, $scope->isAllowed(new ApiContext(Request::create('/'))));
      self::assertSame($allowed, $scope->isDomainAllowed($current));
    }
  }

  public function testTheUrlContextsOfTheUser(): void
  {
    $provider = $this->createStub(UrlContextProviderInterface::class);
    $provider->method('getCurrentContext')->willReturn(new UrlContext('docs', 'fr'));
    $urlScope = $this->createStub(UrlContextScopeInterface::class);
    $urlScope->method('isAllowed')->willReturnCallback(static fn (UrlContext $context): bool => 'austral' === $context->domainId);
    $languages = new ContentLanguages([]);

    self::assertFalse(new ApiExplorerScope($languages, $this->httpRequest(), $provider, new AdminUrlContexts($provider, $languages, [$urlScope]))->isAllowed(new ApiContext(Request::create('/'))));
    self::assertTrue(new ApiExplorerScope($languages, $this->httpRequest(), $provider, new AdminUrlContexts($provider, $languages))->isAllowed(new ApiContext(Request::create('/'))), 'Without restriction.');
  }

  public function testTheLanguageOfTheSiteByDefault(): void
  {
    $httpRequest = $this->createMock(HttpRequest::class);
    $httpRequest->expects(self::once())->method('setLanguage')->with(null);

    new ApiExplorerScope(new ContentLanguages([]), $httpRequest)->prepare();
  }

  /**
   * httpRequest
   *
   * @return HttpRequest<object>
   */
  private function httpRequest(): HttpRequest
  {
    $httpRequest = $this->createStub(HttpRequest::class);
    $httpRequest->method('getLanguage')->willReturn('fr');

    return $httpRequest;
  }
}
