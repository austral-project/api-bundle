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

namespace Austral\ApiBundle\Repository;

use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\EntityBundle\Repository\EntityRepository;

/**
 * Austral Api Token Repository.
 *
 * @extends EntityRepository<ApiTokenInterface>
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class ApiTokenRepository extends EntityRepository
{
  /**
   * retrieveByHash
   *
   * @param string $hash SHA-256 of the token
   *
   * @return ApiTokenInterface|null
   */
  public function retrieveByHash(string $hash): ?ApiTokenInterface
  {
    $token = $this->createQueryBuilder('root')
      ->where('root.tokenHash = :hash')
      ->setParameter('hash', $hash)
      ->getQuery()
      ->getOneOrNullResult();

    return $token instanceof ApiTokenInterface ? $token : null;
  }

  /**
   * selectAllTokens
   *
   * @return list<ApiTokenInterface> The last created first
   */
  public function selectAllTokens(): array
  {
    /** @var list<ApiTokenInterface> $tokens */
    $tokens = $this->createQueryBuilder('root')
      ->orderBy('root.createdAt', 'DESC')
      ->getQuery()
      ->getResult();

    return $tokens;
  }
}
