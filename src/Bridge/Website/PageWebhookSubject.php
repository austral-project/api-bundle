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

namespace Austral\ApiBundle\Bridge\Website;

use Austral\ApiBundle\Webhook\WebhookContent;
use Austral\ApiBundle\Webhook\WebhookSubjectInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Routing\UrlGenerator;
use Austral\WebsiteBundle\Entity\Interfaces\PageInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Austral Page Webhook Subject.
 *
 * The webhooks of the pages (resource "pages"): a page created, changed or deleted, with the absolute URLs of all its
 * contexts; a URL of a page changed (its status: published, unpublished, its path...) is a change of the page, with
 * this URL. The domain is the one of the URLs when they all have the same, null otherwise (every domain).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class PageWebhookSubject implements WebhookSubjectInterface
{
  /**
   * PageWebhookSubject constructor
   *
   * @param UrlParameterEntityManager<object> $urlParameters
   * @param UrlObjectRegistry<object>         $urlObjectRegistry
   * @param UrlGenerator<object>              $urlGenerator
   */
  public function __construct(
    private UrlParameterEntityManager $urlParameters,
    private UrlObjectRegistry $urlObjectRegistry,
    private UrlGenerator $urlGenerator,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function supports(object $object): bool
  {
    return $object instanceof PageInterface || ($object instanceof UrlParameterInterface && is_a((string) $object->getObjectClass(), PageInterface::class, true));
  }

  /**
   * {@inheritDoc}
   */
  public function describe(object $object): ?WebhookContent
  {
    if ($object instanceof UrlParameterInterface)
    {
      $id = $object->getObjectId();

      return null !== $id ? $this->content($id, [$object]) : null;
    }
    if (!$object instanceof PageInterface)
    {
      return null;
    }
    $urlParameters = $this->urlParameters->getRepository()?->selectByObject($this->urlObjectRegistry->getObjectClass($object), $object->getId()) ?? [];

    return $this->content($object->getId(), $urlParameters);
  }

  /**
   * content
   *
   * @param string                              $id
   * @param list<UrlParameterInterface<object>> $urlParameters
   *
   * @return WebhookContent
   */
  private function content(string $id, array $urlParameters): WebhookContent
  {
    $urls = [];
    $domainIds = [];
    foreach ($urlParameters as $urlParameter)
    {
      $url = $this->urlGenerator->generate($urlParameter, [], null, UrlGeneratorInterface::ABSOLUTE_URL);
      if (null !== $url)
      {
        $urls[] = $url;
      }
      $domainIds[(string) $urlParameter->getDomainId()] = true;
    }
    $domainIds = array_keys($domainIds);

    return new WebhookContent(PagesResource::NAME, $id, array_values(array_unique($urls)), 1 === \count($domainIds) && '' !== (string) $domainIds[0] ? (string) $domainIds[0] : null);
  }
}
