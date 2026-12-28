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

namespace Austral\ApiBundle\Tests\Bridge\ContentBlock;

use Austral\ApiBundle\Bridge\ContentBlock\BlocksNormalizerExtension;
use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Austral\ContentBlockBundle\Area\AreaRegistry;
use Austral\ContentBlockBundle\Render\ContentBlockRenderer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The bridge with content-block-bundle: the blocks of each area of the class of an object, on the channel of the API,
 * in the language of the data (the language of the URL of a page), the areas without block left out.
 */
#[CoversClass(BlocksNormalizerExtension::class)]
final class BlocksNormalizerExtensionTest extends TestCase
{
  public function testTheBlocksByArea(): void
  {
    $article = new Article('1', 'Austral');
    $calls = [];
    $renderer = $this->createMock(ContentBlockRenderer::class);
    $renderer->method('normalizeObject')->willReturnCallback(static function (object $object, string $area, array $options) use (&$calls): ?array {
      $calls[] = [$area, $options];
      if (!$object instanceof Article)
      {
        return null;
      }

      return match ($area)
      {
        'master' => ['area' => 'master', 'blocks' => [['keyname' => 'text']]],
        'aside' => ['area' => 'aside', 'blocks' => []],
        default => null,
      };
    });
    $extension = new BlocksNormalizerExtension($renderer, new AreaRegistry(['Article' => ['aside', 'hero']]), 'api');
    $context = ApiContext::fromRequest(Request::create('/api/v1/articles/1', 'GET', ['language' => 'en']));

    self::assertTrue($extension->supports($article, $context));
    self::assertSame(['id' => '1', 'language' => 'fr', 'blocks' => ['master' => [['keyname' => 'text']]]], $extension->extend($article, ['id' => '1', 'language' => 'fr'], $context));
    self::assertSame([['master', ['channel' => 'api', 'locale' => 'fr']], ['aside', ['channel' => 'api', 'locale' => 'fr']], ['hero', ['channel' => 'api', 'locale' => 'fr']]], $calls, 'The language of the data.');

    $calls = [];
    self::assertSame(['id' => '1'], $extension->extend(new \stdClass(), ['id' => '1'], $context), 'No owner of blocks.');
    self::assertSame([['master', ['channel' => 'api', 'locale' => 'en']]], $calls, 'The language of the request.');
  }
}
