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

namespace Austral\ApiBundle\Bridge\Domain;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Context\ApiContextInitializerInterface;
use Austral\DomainBundle\Services\DomainsManagement;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Domain Context Initializer.
 *
 * The domain asked for (?domain=, its key or its id) becomes the current domain of domain-bundle
 * (DomainsManagement::setCurrentDomain()), the domain of the host of the request otherwise; the language asked for
 * (?language=) is applied to the domains (DomainsManagement::applyRequestLanguage()). The URL context of seo-bundle,
 * the content and the variables of the site follow them. An unknown domain, a virtual domain or a redirection is a 404.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DomainContextInitializer implements ApiContextInitializerInterface
{
  /**
   * DomainContextInitializer constructor
   *
   * @param DomainsManagement<object> $domainsManagement
   */
  public function __construct(
    private DomainsManagement $domainsManagement,
  ) {
  }

  /**
   * {@inheritDoc}
   *
   * @throws NotFoundHttpException when the domain asked for is unknown
   */
  public function initialize(ApiContext $context): void
  {
    $name = $context->getDomain();
    if (null !== $name)
    {
      $domain = $this->domainsManagement->getDomainById($name);
      if (null === $domain || $domain->getIsVirtual() || $domain->getIsRedirect() || !$domain->getIsEnabled())
      {
        throw new NotFoundHttpException(\sprintf('No domain "%s".', $name));
      }
      $this->domainsManagement->setCurrentDomain($domain);
    }
    $this->domainsManagement->applyRequestLanguage($context->getRequestedLanguage());
  }
}
