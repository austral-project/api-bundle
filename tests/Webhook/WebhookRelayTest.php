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

namespace Austral\ApiBundle\Tests\Webhook;

use Austral\ApiBundle\Listener\WebhookDoctrineListener;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Austral\ApiBundle\Tests\Fixtures\Resource\ArticlePart;
use Austral\ApiBundle\Tests\Fixtures\Resource\ArticlePartRelay;
use Austral\ApiBundle\Tests\Fixtures\Resource\ArticleWebhookSubject;
use Austral\ApiBundle\Webhook\WebhookContent;
use Austral\ApiBundle\Webhook\WebhookDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A change of an object that is not a subject (a translation, a block) is sent as a change of the subject found by the
 * relays.
 */
#[CoversClass(WebhookDoctrineListener::class)]
final class WebhookRelayTest extends TestCase
{
  /**
   * @var list<array{0: string, 1: string}> The events added to the dispatcher: event and id
   */
  private array $events = [];

  /**
   * testABlockChangedAloneIsAChangeOfItsPage
   *
   * @return void
   */
  public function testABlockChangedAloneIsAChangeOfItsPage(): void
  {
    $article = new Article('3', 'Demo');
    $translation = new ArticlePart($article);
    $block = new ArticlePart($translation);
    $listener = $this->listener();

    $listener->postUpdate(new PostUpdateEventArgs($block, $this->entityManager()));
    $listener->postPersist(new PostPersistEventArgs(new ArticlePart($block), $this->entityManager()));
    $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

    self::assertSame([[WebhookDispatcher::EVENT_UPDATED, '3']], $this->events, 'Once, as a change: a value of a block, then the block, the translation and the page.');
  }

  /**
   * testADeletedBlockIsAChangeOfItsPage
   *
   * @return void
   */
  public function testADeletedBlockIsAChangeOfItsPage(): void
  {
    $article = new Article('3', 'Demo');
    $listener = $this->listener();

    $listener->preRemove(new PreRemoveEventArgs(new ArticlePart($article), $this->entityManager()));
    $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

    self::assertSame([[WebhookDispatcher::EVENT_UPDATED, '3']], $this->events);
  }

  /**
   * testAPageDeletedWithItsBlocksIsOnlyDeleted
   *
   * @return void
   */
  public function testAPageDeletedWithItsBlocksIsOnlyDeleted(): void
  {
    $article = new Article('3', 'Demo');
    $listener = $this->listener();

    $listener->preRemove(new PreRemoveEventArgs(new ArticlePart($article), $this->entityManager()));
    $listener->preRemove(new PreRemoveEventArgs($article, $this->entityManager()));
    $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

    self::assertSame([[WebhookDispatcher::EVENT_DELETED, '3']], $this->events);
  }

  /**
   * testAPageCreatedWithItsBlocksIsCreated
   *
   * @return void
   */
  public function testAPageCreatedWithItsBlocksIsCreated(): void
  {
    $article = new Article('3', 'Demo');
    $listener = $this->listener();

    $listener->postPersist(new PostPersistEventArgs(new ArticlePart($article), $this->entityManager()));
    $listener->postPersist(new PostPersistEventArgs($article, $this->entityManager()));
    $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

    self::assertSame([[WebhookDispatcher::EVENT_CREATED, '3']], $this->events);
  }

  /**
   * testAnObjectWithoutSubjectIsNotSent
   *
   * @return void
   */
  public function testAnObjectWithoutSubjectIsNotSent(): void
  {
    $listener = $this->listener();

    $listener->postUpdate(new PostUpdateEventArgs(new ArticlePart(null), $this->entityManager()));
    $listener->postUpdate(new PostUpdateEventArgs(new \stdClass(), $this->entityManager()));
    $listener->postFlush(new PostFlushEventArgs($this->entityManager()));

    self::assertSame([], $this->events);
  }

  /**
   * listener
   *
   * @return WebhookDoctrineListener
   */
  private function listener(): WebhookDoctrineListener
  {
    $dispatcher = $this->createMock(WebhookDispatcher::class);
    $dispatcher->method('add')->willReturnCallback(function (string $event, WebhookContent $content): void {
      $this->events[] = [$event, $content->id];
    });

    return new WebhookDoctrineListener([new ArticleWebhookSubject()], $dispatcher, [new ArticlePartRelay()]);
  }

  /**
   * entityManager
   *
   * @return EntityManagerInterface
   */
  private function entityManager(): EntityManagerInterface
  {
    return $this->createStub(EntityManagerInterface::class);
  }
}
