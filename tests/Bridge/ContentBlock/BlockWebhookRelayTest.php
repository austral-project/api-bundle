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

use Austral\ApiBundle\Bridge\ContentBlock\BlockWebhookRelay;
use Austral\ApiBundle\Webhook\TranslationWebhookRelay;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Austral\Contracts\Translate\TranslateChildInterface;
use Austral\Contracts\Translate\TranslateMasterInterface;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A value of a block relays to its block, a block to its owner (the translation of a page), a translation to its master
 * (the page).
 */
#[CoversClass(BlockWebhookRelay::class)]
#[CoversClass(TranslationWebhookRelay::class)]
final class BlockWebhookRelayTest extends TestCase
{
  /**
   * testTheBlocksRelayToTheirOwner
   *
   * @return void
   */
  public function testTheBlocksRelayToTheirOwner(): void
  {
    $owner = new \stdClass();
    $component = $this->createStub(ComponentInterface::class);
    $component->method('getObjectClassname')->willReturn('PageTranslate');
    $component->method('getObjectId')->willReturn('12');
    $value = $this->createStub(ComponentValueInterface::class);
    $value->method('getComponent')->willReturn($component);
    $resolver = $this->createStub(OwnerClassResolver::class);
    $resolver->method('resolve')->willReturnMap([['PageTranslate', \stdClass::class], ['Unknown', null]]);
    $entityManager = $this->createMock(EntityManagerInterface::class);
    $entityManager->method('find')->with(\stdClass::class, '12')->willReturn($owner);
    $relay = new BlockWebhookRelay($resolver, $entityManager);

    self::assertTrue($relay->supports($component));
    self::assertTrue($relay->supports($value));
    self::assertFalse($relay->supports($owner));
    self::assertSame($component, $relay->relay($value));
    self::assertSame($owner, $relay->relay($component));

    $unknown = $this->createStub(ComponentInterface::class);
    $unknown->method('getObjectClassname')->willReturn('Unknown');
    $unknown->method('getObjectId')->willReturn('1');
    self::assertNull($relay->relay($unknown), 'An owner that is not an entity with blocks.');
    self::assertNull($relay->relay($this->createStub(ComponentInterface::class)), 'A block without owner.');
  }

  /**
   * testAValueWithoutBlockAndAnOwnerThatCannotBeLoaded
   *
   * @return void
   */
  public function testAValueWithoutBlockAndAnOwnerThatCannotBeLoaded(): void
  {
    $value = $this->createStub(ComponentValueInterface::class);
    $value->method('getComponent')->willThrowException(new \LogicException('No block.'));
    $component = $this->createStub(ComponentInterface::class);
    $component->method('getObjectClassname')->willReturn('PageTranslate');
    $component->method('getObjectId')->willReturn('12');
    $resolver = $this->createStub(OwnerClassResolver::class);
    $resolver->method('resolve')->willReturn(\stdClass::class);
    $entityManager = $this->createStub(EntityManagerInterface::class);
    $entityManager->method('find')->willThrowException(new \RuntimeException('Lost connection.'));
    $relay = new BlockWebhookRelay($resolver, $entityManager);

    self::assertNull($relay->relay($value));
    self::assertNull($relay->relay($component), 'Never breaks the save.');
  }

  /**
   * testATranslationRelaysToItsMaster
   *
   * @return void
   */
  public function testATranslationRelaysToItsMaster(): void
  {
    $master = $this->createStub(TranslateMasterInterface::class);
    $translation = $this->createStub(TranslateChildInterface::class);
    $translation->method('getMaster')->willReturn($master);
    $relay = new TranslationWebhookRelay();

    self::assertTrue($relay->supports($translation));
    self::assertFalse($relay->supports($master));
    self::assertSame($master, $relay->relay($translation));
  }
}
