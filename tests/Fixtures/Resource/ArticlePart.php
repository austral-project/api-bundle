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

/**
 * A part of a page (a translation, a block, a value of a block), with the object it changes.
 */
final readonly class ArticlePart
{
  /**
   * ArticlePart constructor
   *
   * @param object|null $parent
   */
  public function __construct(public ?object $parent)
  {
  }
}
