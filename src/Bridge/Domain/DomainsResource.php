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

namespace Austral\ApiBundle\Bridge\Domain;

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\DomainBundle\Services\DomainsManagement;

/**
 * Austral Domains Resource.
 *
 * The domains of domain-bundle and their languages, without the virtual domains (environments) and the redirections:
 * GET <path>/v1/domains, GET <path>/v1/domains/{id} (its id or its key). A domain of a language gives its master
 * domain; a front-end uses the key or the id with ?domain=.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class DomainsResource implements ApiResourceInterface
{
  /**
   * DomainsResource constructor
   *
   * @param DomainsManagement<object> $domainsManagement
   */
  public function __construct(
    private DomainsManagement $domainsManagement,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'domains';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The domains of the site and their languages.';
  }

  /**
   * {@inheritDoc}
   */
  public function getItemSchema(): array
  {
    return [
      'type' => 'object',
      'properties' => [
        'id' => ['type' => 'string'],
        'keyname' => ['type' => ['string', 'null']],
        'name' => ['type' => 'string'],
        'host' => ['type' => 'string', 'example' => 'www.austral.test'],
        'url' => ['type' => 'string', 'format' => 'uri'],
        'language' => ['type' => ['string', 'null']],
        'isMaster' => ['type' => 'boolean'],
        'isLanguage' => ['type' => 'boolean', 'description' => 'A domain of a language of its master domain.'],
        'master' => ['type' => ['string', 'null'], 'description' => 'Id of the master domain of a domain of a language.'],
        'onePage' => ['type' => 'boolean'],
      ],
      'required' => ['id', 'name', 'host', 'url'],
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getCollectionSchema(): array
  {
    return ['type' => 'array', 'items' => OpenApiBuilder::itemReference($this->getName())];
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
    $domains = [];
    foreach ($this->domainsManagement->getDomainsWithoutVirtual() as $host => $domain)
    {
      if (!$domain->getIsRedirect())
      {
        $domains[] = self::normalize($domain, (string) $host);
      }
    }

    return $domains;
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    $domain = $this->domainsManagement->getDomainById($id);
    if (null === $domain)
    {
      return null;
    }
    foreach ($this->domainsManagement->getDomainsWithoutVirtual() as $host => $one)
    {
      if ($one->getId() === $domain->getId() && !$one->getIsRedirect())
      {
        return self::normalize($one, (string) $host);
      }
    }

    return null;
  }

  /**
   * normalize
   *
   * @param DomainInterface<object> $domain
   * @param string                  $host   Host of the domain in the current environment
   *
   * @return array<string, mixed>
   */
  public static function normalize(DomainInterface $domain, string $host): array
  {
    return [
      'id' => $domain->getId(),
      'keyname' => $domain->getKeyname(),
      'name' => $domain->getName(),
      'host' => $host,
      'url' => $domain->getScheme().'://'.$host,
      'language' => $domain->getLanguage(),
      'isMaster' => $domain->getIsMaster(),
      'isLanguage' => $domain->getIsTranslate(),
      'master' => $domain->getIsTranslate() ? $domain->getMaster()?->getId() : null,
      'onePage' => $domain->getOnePage(),
    ];
  }
}
