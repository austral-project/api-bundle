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

namespace Austral\ApiBundle\Security;

use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;

/**
 * Austral Issued Api Token.
 *
 * A token just created by the ApiTokenIssuer: the saved entity and the token itself, to show once. The token is
 * never stored; it is hidden from the dumps (var_dump, the profiler, the logs of an object).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class IssuedApiToken
{
  /**
   * IssuedApiToken constructor
   *
   * @param ApiTokenInterface $entity
   * @param string            $token  The token itself
   */
  public function __construct(
    public ApiTokenInterface $entity,
    #[\SensitiveParameter] public string $token,
  ) {
  }

  /**
   * __debugInfo
   * The token is not dumped.
   *
   * @return array<string, mixed>
   */
  public function __debugInfo(): array
  {
    return ['entity' => $this->entity, 'token' => '*****'];
  }
}
