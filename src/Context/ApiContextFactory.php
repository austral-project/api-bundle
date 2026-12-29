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

use Austral\ApiBundle\Security\ApiTokenResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Austral Api Context Factory.
 *
 * The context of a request of the API: its parameters, its token (ApiTokenResolver: 401 for an invalid
 * token), then applied by the context initializers (tag austral_api.context_initializer).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiContextFactory
{
  /**
   * ApiContextFactory constructor
   *
   * @param ApiTokenResolver                         $tokenResolver
   * @param iterable<ApiContextInitializerInterface> $initializers
   */
  public function __construct(
    private readonly ApiTokenResolver $tokenResolver,
    private readonly iterable $initializers = [],
  ) {
  }

  /**
   * create
   *
   * @param Request $request
   *
   * @return ApiContext
   *
   * @throws HttpExceptionInterface when the token is not valid (401) or an initializer refuses the context
   */
  public function create(Request $request): ApiContext
  {
    return $this->initialize(ApiContext::fromRequest($request, $this->tokenResolver->resolve($request)));
  }

  /**
   * initialize
   * Applies a context to the services of the site (the initializers). create() checks the token first: only a caller
   * that checks the access itself calls it alone (the explorer of the admin).
   *
   * @param ApiContext $context
   *
   * @return ApiContext
   *
   * @throws HttpExceptionInterface when an initializer refuses the context
   */
  public function initialize(ApiContext $context): ApiContext
  {
    foreach ($this->initializers as $initializer)
    {
      $initializer->initialize($context);
    }

    return $context;
  }
}
