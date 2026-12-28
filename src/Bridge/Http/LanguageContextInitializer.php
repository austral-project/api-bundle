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

namespace Austral\ApiBundle\Bridge\Http;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Context\ApiContextInitializerInterface;
use Austral\HttpBundle\Services\HttpRequest;

/**
 * Austral Language Context Initializer.
 *
 * The language asked for (?language=) given to the request of http-bundle (HttpRequest::setLanguage()): the URL
 * context of a site with a single domain (seo-bundle) and the content are in this language. Without ?language=, the
 * language of the site is not changed.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class LanguageContextInitializer implements ApiContextInitializerInterface
{
  /**
   * LanguageContextInitializer constructor
   *
   * @param HttpRequest<object> $httpRequest
   */
  public function __construct(
    private HttpRequest $httpRequest,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function initialize(ApiContext $context): void
  {
    if (null !== $context->getRequestedLanguage())
    {
      $this->httpRequest->setLanguage($context->getRequestedLanguage());
    }
  }
}
