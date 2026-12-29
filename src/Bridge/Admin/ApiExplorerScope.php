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

namespace Austral\ApiBundle\Bridge\Admin;

use Austral\AdminBundle\Module\ContentLanguages;
use Austral\ApiBundle\Context\ApiContext;
use Austral\DomainBundle\Scope\DomainScopeInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SeoBundle\Bridge\Admin\AdminUrlContexts;
use Austral\SeoBundle\Context\UrlContextProviderInterface;

/**
 * Austral Api Explorer Scope.
 *
 * What the current user of the admin may read with the explorer of the API: the sites and the languages of his content, as
 * everywhere in the admin (ContentLanguages of admin-bundle, DomainScopeInterface of domain-bundle, AdminUrlContexts of
 * seo-bundle). The API itself has no user: a token reads every site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiExplorerScope
{
  /**
   * ApiExplorerScope constructor
   *
   * @param ContentLanguages                 $contentLanguages
   * @param HttpRequest<object>              $httpRequest
   * @param UrlContextProviderInterface|null $urlContextProvider With seo-bundle
   * @param AdminUrlContexts|null            $adminUrlContexts   With seo-bundle
   * @param DomainsManagement<object>|null   $domainsManagement  With domain-bundle
   * @param DomainScopeInterface|null        $domainScope        With domain-bundle
   */
  public function __construct(
    private ContentLanguages $contentLanguages,
    private HttpRequest $httpRequest,
    private ?UrlContextProviderInterface $urlContextProvider = null,
    private ?AdminUrlContexts $adminUrlContexts = null,
    private ?DomainsManagement $domainsManagement = null,
    private ?DomainScopeInterface $domainScope = null,
  ) {
  }

  /**
   * prepare
   * Before the context is applied: the language of the site by default, as the API, not the one of the interface of
   * the admin.
   *
   * @return void
   */
  public function prepare(): void
  {
    $this->httpRequest->setLanguage(null);
  }

  /**
   * isAllowed
   * Whether the user may read the site and the language of a context already applied (ApiContextFactory::initialize()),
   * the ones by default included.
   *
   * @param ApiContext $context
   *
   * @return bool
   */
  public function isAllowed(ApiContext $context): bool
  {
    $urlContext = $this->urlContextProvider?->getCurrentContext();
    if (null !== $urlContext && null !== $this->adminUrlContexts && !$this->adminUrlContexts->isAllowed($urlContext))
    {
      return false;
    }
    $languages = array_unique([$context->getRequestedLanguage() ?? $this->httpRequest->getLanguage(), $urlContext->language ?? $this->httpRequest->getLanguage()]);
    foreach ($this->contentLanguages->isRestricted() ? $languages : [] as $language)
    {
      if (!$this->contentLanguages->isAllowed($language))
      {
        return false;
      }
    }
    $domain = $this->domainsManagement?->getCurrentDomain();

    return null === $domain || $this->isDomainAllowed($domain->getId());
  }

  /**
   * isDomainAllowed
   *
   * @param string $id
   *
   * @return bool
   */
  public function isDomainAllowed(string $id): bool
  {
    $ids = $this->domainScope?->domainIds();

    return null === $ids || \in_array($id, $ids, true);
  }
}
