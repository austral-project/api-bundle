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

use Austral\ApiBundle\Context\ApiContext;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\WebsiteBundle\Config\ConfigVariable;

/**
 * Austral Config Resource.
 *
 * GET <path>/v1/config: the variables of the website (ConfigVariable of website-bundle) in the domain and the language
 * of the request, by key: their type (ConfigType::VALUE_*) and their value (a text escaped as on the website, the URL
 * of an image, of a file or of an internal link, a boolean). Only the variables visible in the API (the key "exposed" of
 * ConfigVariable::getAllVariables(), ConfigInterface::getIsExposed()): a variable can hold a value that no page shows.
 * No element.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ConfigResource implements ApiResourceInterface
{
  /**
   * ConfigResource constructor
   *
   * @param ConfigVariable $configVariable
   */
  public function __construct(
    private ConfigVariable $configVariable,
  ) {
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return 'config';
  }

  /**
   * {@inheritDoc}
   */
  public function getDescription(): string
  {
    return 'The variables of the site visible in the API (texts, images, links...), by key.';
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
    return [
      'type' => 'object',
      'additionalProperties' => [
        'type' => 'object',
        'properties' => [
          'type' => ['type' => 'string'],
          'value' => ['type' => ['string', 'boolean', 'null']],
        ],
      ],
    ];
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
   *
   * @throws \Exception when a variable cannot be read
   */
  public function collection(ApiContext $context): mixed
  {
    $variables = [];
    foreach ($this->configVariable->getAllVariables() as $key => $variable)
    {
      if ($variable['exposed'])
      {
        $variables[$key] = ['type' => $variable['type'], 'value' => $variable['value']];
      }
    }

    return (object) $variables;
  }

  /**
   * {@inheritDoc}
   */
  public function item(ApiContext $context, string $id): mixed
  {
    return null;
  }
}
