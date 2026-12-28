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

use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\Attribute\Cropper;
use Austral\EntityFileBundle\File\Link\Generator;
use Austral\EntityFileBundle\File\Mapping\FieldFileMapping;
use Austral\ToolsBundle\AustralTools;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Image Normalizer.
 *
 * An image of entity-file-bundle for a front-end: {url, width, height, alt, crops: {<cropper>: {url, width, height}}},
 * the URLs absolute (Generator of entity-file-bundle: the original, and each cropper of the field with its crop), the
 * size of the file and of each crop (the box of the crop). Not an image, a private field or a field without file:
 * null. The alternative text is the one given, or the value of the field "<field>Alt" of the object.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ImageNormalizer
{
  /**
   * ImageNormalizer constructor
   *
   * @param Mapping<object>   $mapping
   * @param Generator<object> $generator
   */
  public function __construct(
    private Mapping $mapping,
    private Generator $generator,
  ) {
  }

  /**
   * fieldnames
   * The fields of files of the class of an object.
   *
   * @param FileInterface<object> $object
   *
   * @return list<string>
   */
  public function fieldnames(FileInterface $object): array
  {
    $fieldnames = [];
    foreach ($this->mapping->getFieldsMappingByClass($object->getClassnameForMapping(), FieldFileMapping::class) as $fieldMapping)
    {
      if ($fieldMapping instanceof FieldFileMapping && null !== $fieldMapping->getFieldname())
      {
        $fieldnames[] = $fieldMapping->getFieldname();
      }
    }

    return $fieldnames;
  }

  /**
   * normalize
   *
   * @param FileInterface<object> $object
   * @param string                $fieldname
   * @param string|null           $alt       The alternative text, the value of the field "<field>Alt" by default
   *
   * @return array{url: string, width: int|null, height: int|null, alt: string|null, crops: array<string, array{url: string, width: int|null, height: int|null}>}|null
   *
   * @throws \Exception when the file of the object cannot be read
   */
  public function normalize(FileInterface $object, string $fieldname, ?string $alt = null): ?array
  {
    $fieldMapping = $this->mapping->getFieldsMappingByFieldname($object->getClassnameForMapping(), FieldFileMapping::class, $fieldname);
    if (!$fieldMapping instanceof FieldFileMapping || $fieldMapping->isPrivate())
    {
      return null;
    }
    $filePath = $fieldMapping->getObjectFilePath($object);
    if (null === $filePath || !AustralTools::isImage($filePath))
    {
      return null;
    }
    $url = $this->url($object, $fieldname, 'original');
    if (null === $url)
    {
      return null;
    }
    $size = AustralTools::imageDimension($filePath, true);
    $crops = [];
    foreach ($fieldMapping->croppers->croppers ?? [] as $key => $cropper)
    {
      $cropperKey = $cropper instanceof Cropper ? $cropper->key : (\is_string($key) ? $key : (string) $cropper);
      $cropUrl = null !== $fieldMapping->getCropperByName($cropperKey) ? $this->url($object, $fieldname, $cropperKey) : null;
      if (null !== $cropUrl)
      {
        $data = $fieldMapping->getCropperDataValue($object, $cropperKey);
        $crops[$cropperKey] = ['url' => $cropUrl, 'width' => self::integer($data['width'] ?? null), 'height' => self::integer($data['height'] ?? null)];
      }
    }
    $alt ??= $object->getValueByFieldname($fieldname.'Alt');

    return [
      'url' => $url,
      'width' => self::integer($size['width'] ?? null),
      'height' => self::integer($size['height'] ?? null),
      'alt' => \is_string($alt) && '' !== $alt ? $alt : null,
      'crops' => $crops,
    ];
  }

  /**
   * integer
   * A size as an integer, null when it is not a number.
   *
   * @param mixed $value
   *
   * @return int|null
   */
  public static function integer(mixed $value): ?int
  {
    return is_numeric($value) ? (int) round((float) $value) : null;
  }

  /**
   * url
   *
   * @param FileInterface<object> $object
   * @param string                $fieldname
   * @param string                $type      original, or the key of a cropper
   *
   * @return string|null
   *
   * @throws \Exception
   */
  private function url(FileInterface $object, string $fieldname, string $type): ?string
  {
    return $this->generator->image($object, $fieldname, $type, 'resize', null, null, ['urlType' => UrlGeneratorInterface::ABSOLUTE_URL]);
  }
}
