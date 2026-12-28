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
 * sends them. The objects kept are forgotten between two requests (kernel.reset).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebhookDoctrineListener implements ResetInterface
{
  /**
   * @var array<int, array{0: string, 1: object}> Objects created or changed by the flush in progress, by object id
   */
  private array $saved = [];

  /**
   * WebhookDoctrineListener constructor
   *
   * @param iterable<WebhookSubjectInterface> $subjects
   * @param WebhookDispatcher                 $dispatcher
   */
  public function __construct(
    private readonly iterable $subjects,
    private readonly WebhookDispatcher $dispatcher,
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
   *
   * @param PreRemoveEventArgs $args
   *
   * @return void
   */
  public function preRemove(PreRemoveEventArgs $args): void
  {
    $object = $args->getObject();
    unset($this->saved[spl_object_id($object)]);
    $subject = $this->subject($object);
    $content = $subject?->describe($object);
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
    $this->saved = [];
    foreach ($saved as [$event, $object])
    {
      $content = $this->subject($object)?->describe($object);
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
  }

  /**
   * save
   * Keeps an object of a subject for the end of the flush; a created object stays created.
   *
   * @param string $event
   * @param object $object
   *
   * @return void
   */
  private function save(string $event, object $object): void
  {
    if (null === $this->subject($object))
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
   * subject
   *
   * @param object $object
   *
   * @return WebhookSubjectInterface|null The first subject that supports the object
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
}
