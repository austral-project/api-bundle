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

namespace Austral\ApiBundle\Bridge\ContentBlock;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;

/**
 * Austral Blocks Normalizer Extension.
 *
 * "blocks" in the data of an object with blocks (content-block-bundle): the blocks of each area of its class
 * (AreaRegistry), on the channel of the API (austral_api.content_block.channel, format json), in the language of the
 * data given by the resource ("language": the language of the URL of a page), the language of the request otherwise
 * (ContentBlockRenderer::normalizeObject()). Only the components with an entry for the channel are given (rule of
 * content-block-bundle); an area without block is not given.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class BlocksNormalizerExtension implements ApiNormalizerExtensionInterface
{
  /**
   * BlocksNormalizerExtension constructor
   *
   * @param ContentBlockRenderer $renderer
   * @param AreaRegistry         $areas
   * @param string               $channel  austral_api.content_block.channel
   */
  public function __construct(
    private ContentBlockRenderer $renderer,
    private AreaRegistry $areas,
    private string $channel,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(object $object, ApiContext $context): bool
  {
    return true;
  }

  /**
   * {@inheritDoc}
   */
  public function extend(object $object, array $data, ApiContext $context): array
  {
    $language = \is_string($data['language'] ?? null) ? $data['language'] : $context->getLanguage();
    $blocks = [];
    foreach ($this->areas->areas(new \ReflectionClass($object)->getShortName()) as $area)
    {
      $normalized = $this->renderer->normalizeObject($object, $area, ['channel' => $this->channel, 'locale' => $language]);
      if (null !== $normalized && [] !== $normalized['blocks'])
      {
        $blocks[$area] = $normalized['blocks'];
      }
    }
    if ([] !== $blocks)
    {
      $data['blocks'] = $blocks;
    }

    return $data;
  }
}
