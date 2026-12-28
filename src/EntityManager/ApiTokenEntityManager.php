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

namespace Austral\ApiBundle\EntityManager;

use Austral\ApiBundle\Repository\ApiTokenRepository;
use Austral\EntityBundle\EntityManager\EntityManager;

/**
 * Austral Api Token Entity Manager.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends EntityManager<object>
 */
class ApiTokenEntityManager extends EntityManager
{
  /**
   * {@inheritDoc}
   */
  public function getRepository(?string $entity = null): ?ApiTokenRepository
  {
    return $this->repository instanceof ApiTokenRepository ? $this->repository : null;
  }
}
