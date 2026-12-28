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

namespace Austral\ApiBundle\Tests\Fixtures\Resource;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;

/**
 * Austral Article Extension of the tests.
 *
 * A normalizer extension of the application (tagged by the autoconfiguration): the length of the title of an article.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ArticleExtension implements ApiNormalizerExtensionInterface
{
  /**
   * {@inheritDoc}
   */
  public function supports(object $object, ApiContext $context): bool
  {
    return $object instanceof Article;
  }

  /**
   * {@inheritDoc}
   */
  public function extend(object $object, array $data, ApiContext $context): array
  {
    return $data + ['titleLength' => $object instanceof Article ? mb_strlen($object->getTitle()) : 0];
  }
}
