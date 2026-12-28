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

namespace Austral\ApiBundle\Tests\Fixtures\Resource;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Resource\ApiResourceInterface;

/**
 * Austral Context Resource of the tests.
 *
 * The context of the request as the resources see it (format, language, domain, preview); no element.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ContextResource implements ApiResourceInterface
{
  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'context';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The context of the request.';
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): ?array
  {
    return null;
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return ['type' => 'object'];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionParameters(): array
  {
    return [];
  }

  /**
   * {@inheritDoc}
   */
  public function collection(ApiContext $context): mixed
  {
    return [
      'format' => $context->getRequest()->getRequestFormat(null),
      'language' => $context->getLanguage(),
      'domain' => $context->getDomain(),
      'preview' => $context->isPreview(),
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    return null;
  }
}
