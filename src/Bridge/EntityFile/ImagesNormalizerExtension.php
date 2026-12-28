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

namespace Austral\ApiBundle\Bridge\EntityFile;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Normalizer\ApiNormalizerExtensionInterface;
use Austral\Contracts\File\FileInterface;

/**
 * Austral Images Normalizer Extension.
 *
 * "images" in the data of an object with files (FileInterface of entity-file-bundle): each image of its fields, by
 * field (ImageNormalizer); a field without image is not given.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ImagesNormalizerExtension implements ApiNormalizerExtensionInterface
{
  /**
   * ImagesNormalizerExtension constructor
   *
   * @param ImageNormalizer $imageNormalizer
   */
  public function __construct(
    private ImageNormalizer $imageNormalizer,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(object $object, ApiContext $context): bool
  {
    return $object instanceof FileInterface;
  }

  /**
   * {@inheritDoc}
   *
   * @throws \Exception when a file of the object cannot be read
   */
  public function extend(object $object, array $data, ApiContext $context): array
  {
    if (!$object instanceof FileInterface)
    {
      return $data;
    }
    $images = [];
    foreach ($this->imageNormalizer->fieldnames($object) as $fieldname)
    {
      $image = $this->imageNormalizer->normalize($object, $fieldname);
      if (null !== $image)
      {
        $images[$fieldname] = $image;
      }
    }
    if ([] !== $images)
    {
      $data['images'] = $images;
    }

    return $data;
  }
}
