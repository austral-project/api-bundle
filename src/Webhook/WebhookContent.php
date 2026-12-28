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

namespace Austral\ApiBundle\Webhook;

/**
 * Austral Webhook Content.
 *
 * A content of the API that changed, described by its subject (WebhookSubjectInterface): its resource, its id, its
 * URLs on the site and its domain.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WebhookContent
{
  /**
   * WebhookContent constructor
   *
   * @param string       $type     Name of the resource of the API (pages)
   * @param string       $id
   * @param list<string> $urls     URLs of the content on the site, for the front-end to revalidate them
   * @param string|null  $domainId Id of the domain of the content, null for every domain
   */
  public function __construct(
    public string $type,
    public string $id,
    public array $urls = [],
    public ?string $domainId = null,
  ) {
  }
}
