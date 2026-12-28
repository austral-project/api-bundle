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

use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Austral\ApiBundle\Webhook\WebhookContent;
use Austral\ApiBundle\Webhook\WebhookSubjectInterface;

/**
 * Austral Article Webhook Subject of the tests.
 *
 * The webhooks of the articles (tagged by the autoconfiguration), with their URL on the site.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ArticleWebhookSubject implements WebhookSubjectInterface
{
  /**
   * {@inheritDoc}
   */
  public function supports(object $object): bool
  {
    return $object instanceof Article;
  }

  /**
   * {@inheritDoc}
   */
  public function describe(object $object): ?WebhookContent
  {
    return $object instanceof Article ? new WebhookContent('articles', $object->getId(), ['https://www.austral.test/articles/'.$object->getId()]) : null;
  }
}
