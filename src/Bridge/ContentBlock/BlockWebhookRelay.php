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

use Austral\ApiBundle\Webhook\WebhookRelayInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentInterface;
use Austral\ContentBlockBundle\Entity\Interfaces\ComponentValueInterface;
use Austral\ContentBlockBundle\Owner\OwnerClassResolver;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Austral Block Webhook Relay.
 *
 * A block changes its owner (a page, the translation of a page…), a value of a block changes its block: a block added,
 * changed or deleted in the editor is a change of its page.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class BlockWebhookRelay implements WebhookRelayInterface
{
  /**
   * BlockWebhookRelay constructor
   *
   * @param OwnerClassResolver     $ownerClassResolver
   * @param EntityManagerInterface $entityManager
   * @param LoggerInterface|null   $logger
   */
  public function __construct(
    private OwnerClassResolver $ownerClassResolver,
    private EntityManagerInterface $entityManager,
    private ?LoggerInterface $logger = null,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(object $object): bool
  {
    return $object instanceof ComponentInterface || $object instanceof ComponentValueInterface;
  }

  /**
   * {@inheritDoc}
   */
  public function relay(object $object): ?object
  {
    if ($object instanceof ComponentValueInterface)
    {
      try
      {
        return $object->getComponent();
      }
      catch (\LogicException)
      {
        // The value is not attached to a block yet
        return null;
      }
    }

    return $object instanceof ComponentInterface ? $this->owner($object) : null;
  }

  /**
   * owner
   * The owner of a block (found in the identity map of Doctrine when it is loaded), null when it does not exist.
   *
   * @param ComponentInterface $component
   *
   * @return object|null
   */
  private function owner(ComponentInterface $component): ?object
  {
    $classname = $component->getObjectClassname();
    $id = $component->getObjectId();
    if (null === $classname || null === $id)
    {
      return null;
    }
    try
    {
      $class = $this->ownerClassResolver->resolve($classname);

      return null !== $class ? $this->entityManager->find($class, $id) : null;
    }
    catch (\Throwable $exception)
    {
      $this->logger?->warning('Api webhook: the owner {owner} of a block cannot be loaded: {message}', ['owner' => "{$classname}:{$id}", 'message' => $exception->getMessage()]);

      return null;
    }
  }
}
