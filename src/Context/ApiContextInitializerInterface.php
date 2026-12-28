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

namespace Austral\ApiBundle\Context;

use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Austral Api Context Initializer Interface.
 *
 * Applies the context of a request of the API to the services of the site before the resources read it (the domain
 * and the language of domain-bundle, the language of http-bundle...). A service tagged "austral_api.context_initializer"
 * (automatic for the classes of the application that implement it); the priority of the tag orders them, the highest
 * first.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ApiContextInitializerInterface
{
  /**
   * initialize
   *
   * @param ApiContext $context
   *
   * @return void
   *
   * @throws HttpExceptionInterface when the context cannot be applied (an unknown domain: 404)
   */
  public function initialize(ApiContext $context): void;
}
