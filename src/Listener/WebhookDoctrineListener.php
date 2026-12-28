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

namespace Austral\ApiBundle\Listener;

use Austral\ApiBundle\Webhook\WebhookDispatcher;
use Austral\ApiBundle\Webhook\WebhookRelayInterface;
use Austral\ApiBundle\Webhook\WebhookSubjectInterface;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Event\PostPersistEventArgs;
use Doctrine\ORM\Event\PostUpdateEventArgs;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Austral Webhook Doctrine Listener.
 *
 * The creation (postPersist), the change (postUpdate) and the deletion (preRemove) of the objects of the subjects of
 * the webhooks (tag austral_api.webhook_subject): a created or changed object is described after the flush (its URLs
 * are known then), a deleted object before its deletion; the events go to the WebhookDispatcher at postFlush, which
 * sends them. An object that is not a subject is followed by the relays (tag austral_api.webhook_relay) to the subject
 * it changes (the translation of a page, a block of the page…): its creation, change or deletion is a change of this
 * subject. The objects kept are forgotten between two requests (kernel.reset).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebhookDoctrineListener implements ResetInterface
{
  /**
   * The most relays followed from an object to its subject.
   */
  public const int MAX_RELAYS = 5;

  /**
   * @var array<int, array{0: string, 1: object}> Objects created or changed by the flush in progress, by object id
   */
  private array $saved = [];

  /**
   * @var array<int, true> Objects of the subjects deleted by the flush in progress, by object id
   */
  private array $deleted = [];

  /**
   * WebhookDoctrineListener constructor
   *
   * @param iterable<WebhookSubjectInterface> $subjects
   * @param WebhookDispatcher                 $dispatcher
   * @param iterable<WebhookRelayInterface>   $relays
   */
  public function __construct(
    private readonly iterable $subjects,
    private readonly WebhookDispatcher $dispatcher,
    private readonly iterable $relays = [],
  ) {
  }

  /**
   * postPersist
   *
   * @param PostPersistEventArgs $args
   *
   * @return void
   */
  public function postPersist(PostPersistEventArgs $args): void
  {
    $this->save(WebhookDispatcher::EVENT_CREATED, $args->getObject());
  }

  /**
   * postUpdate
   *
   * @param PostUpdateEventArgs $args
   *
   * @return void
   */
  public function postUpdate(PostUpdateEventArgs $args): void
  {
    $this->save(WebhookDispatcher::EVENT_UPDATED, $args->getObject());
  }

  /**
   * preRemove
   * A subject is described now (its URLs are deleted with it); another object is a change of its subject.
   *
   * @param PreRemoveEventArgs $args
   *
   * @return void
   */
  public function preRemove(PreRemoveEventArgs $args): void
  {
    $object = $args->getObject();
    $subject = $this->subject($object);
    if (null === $subject)
    {
      $this->save(WebhookDispatcher::EVENT_UPDATED, $object);

      return;
    }
    $id = spl_object_id($object);
    unset($this->saved[$id]);
    $this->deleted[$id] = true;
    $content = $subject->describe($object);
    if (null !== $content)
    {
      $this->dispatcher->add(WebhookDispatcher::EVENT_DELETED, $content);
    }
  }

  /**
   * postFlush
   *
   * @param PostFlushEventArgs $args
   *
   * @return void
   */
  public function postFlush(PostFlushEventArgs $args): void
  {
    $saved = $this->saved;
    $deleted = $this->deleted;
    $this->saved = [];
    $this->deleted = [];
    $targets = [];
    foreach ($saved as [$event, $object])
    {
      [$event, $target] = $this->target($event, $object);
      $id = null !== $target ? spl_object_id($target) : null;
      if (null === $id || isset($deleted[$id]))
      {
        continue;
      }
      if (WebhookDispatcher::EVENT_CREATED !== ($targets[$id][0] ?? null))
      {
        $targets[$id] = [$event, $target];
      }
    }
    foreach ($targets as [$event, $target])
    {
      $content = $this->subject($target)?->describe($target);
      if (null !== $content)
      {
        $this->dispatcher->add($event, $content);
      }
    }
    $this->dispatcher->dispatch();
  }

  /**
   * {@inheritDoc}
   */
  public function reset(): void
  {
    $this->saved = [];
    $this->deleted = [];
  }

  /**
   * save
   * Keeps an object of a subject, or an object that a relay follows, for the end of the flush (the relays are followed
   * then, when the flush is over); a created object stays created.
   *
   * @param string $event
   * @param object $object
   *
   * @return void
   */
  private function save(string $event, object $object): void
  {
    if (null === $this->subject($object) && !$this->isRelayed($object))
    {
      return;
    }
    $id = spl_object_id($object);
    if (WebhookDispatcher::EVENT_CREATED !== ($this->saved[$id][0] ?? null))
    {
      $this->saved[$id] = [$event, $object];
    }
  }

  /**
   * target
   * The object of the subject of an object: the object itself, or the subject found by the relays (then changed), with
   * the event; no object when no subject is found.
   *
   * @param string $event
   * @param object $object
   *
   * @return array{0: string, 1: object|null}
   */
  private function target(string $event, object $object): array
  {
    $target = $object;
    for ($relays = 0; null === $this->subject($target); ++$relays)
    {
      $next = $relays < self::MAX_RELAYS ? $this->relay($target) : null;
      if (null === $next || $next === $target)
      {
        return [$event, null];
      }
      $target = $next;
      $event = WebhookDispatcher::EVENT_UPDATED;
    }

    return [$event, $target];
  }

  /**
   * subject
   *
   * @param object $object
   *
   * @return WebhookSubjectInterface|null
   */
  private function subject(object $object): ?WebhookSubjectInterface
  {
    foreach ($this->subjects as $subject)
    {
      if ($subject->supports($object))
      {
        return $subject;
      }
    }

    return null;
  }

  /**
   * isRelayed
   *
   * @param object $object
   *
   * @return bool
   */
  private function isRelayed(object $object): bool
  {
    foreach ($this->relays as $relay)
    {
      if ($relay->supports($object))
      {
        return true;
      }
    }

    return false;
  }

  /**
   * relay
   * The object changed by the change of an object, by the first relay that supports it.
   *
   * @param object $object
   *
   * @return object|null
   */
  private function relay(object $object): ?object
  {
    foreach ($this->relays as $relay)
    {
      if ($relay->supports($object))
      {
        return $relay->relay($object);
      }
    }

    return null;
  }
}
