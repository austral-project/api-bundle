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

namespace Austral\ApiBundle\Tests\Bridge\EntityFile;

use Austral\ApiBundle\Bridge\EntityFile\ImageNormalizer;
use Austral\ApiBundle\Bridge\EntityFile\ImagesNormalizerExtension;
use Austral\ApiBundle\Context\ApiContext;
use Austral\Contracts\File\FileInterface;
use Austral\EntityBundle\Mapping\Mapping;
use Austral\EntityFileBundle\File\Link\Generator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The bridge with entity-file-bundle, without file: an object without field of file has no image, a field that is not
 * mapped is not an image. The images with their files and crops need the mapping of entity-file-bundle (an
 * application): they are not tested here.
 */
#[CoversClass(ImageNormalizer::class)]
#[CoversClass(ImagesNormalizerExtension::class)]
final class ImagesTest extends TestCase
{
  public function testAnObjectWithoutImage(): void
  {
    $mapping = $this->createMock(Mapping::class);
    $mapping->method('getFieldsMappingByClass')->willReturn([]);
    $mapping->method('getFieldsMappingByFieldname')->willReturn(null);
    $normalizer = new ImageNormalizer($mapping, $this->createMock(Generator::class));
    $extension = new ImagesNormalizerExtension($normalizer);
    $object = $this->createMock(FileInterface::class);
    $object->method('getClassnameForMapping')->willReturn('App\\Entity\\Page');
    $context = new ApiContext(Request::create('/api/v1/pages/1'));

    self::assertTrue($extension->supports($object, $context));
    self::assertFalse($extension->supports(new \stdClass(), $context));
    self::assertSame(['id' => '1'], $extension->extend($object, ['id' => '1'], $context));
    self::assertNull($normalizer->normalize($object, 'image'));
    self::assertSame(12, ImageNormalizer::integer('11.6'));
    self::assertNull(ImageNormalizer::integer('wide'));
  }
}
