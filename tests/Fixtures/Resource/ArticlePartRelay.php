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

use Austral\ApiBundle\Webhook\WebhookRelayInterface;

/**
 * The relay of the parts of the pages.
 */
final readonly class ArticlePartRelay implements WebhookRelayInterface
{
  /**
   * {@inheritDoc}
   */
  public function supports(object $object): bool
  {
    return $object instanceof ArticlePart;
  }

  /**
   * {@inheritDoc}
   */
  public function relay(object $object): ?object
  {
    return $object instanceof ArticlePart ? $object->parent : null;
  }
}
