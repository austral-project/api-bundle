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

namespace Austral\ApiBundle\Resource;

/**
 * Austral Api Resource Registry.
 *
 * The resources of the API (tag austral_api.resource), by name, known at their first use.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiResourceRegistry
{
  /**
   * @var array<string, ApiResourceInterface>|null
   */
  private ?array $resources = null;

  /**
   * ApiResourceRegistry constructor
   *
   * @param iterable<ApiResourceInterface> $taggedResources
   */
  public function __construct(
    private readonly iterable $taggedResources = [],
  ) {
  }

  /**
   * get
   *
   * @param string $name
   *
   * @return ApiResourceInterface|null
   *
   * @throws \LogicException when two resources have the same name or a name is not valid
   */
  public function get(string $name): ?ApiResourceInterface
  {
    return $this->all()[$name] ?? null;
  }

  /**
   * all
   *
   * @return array<string, ApiResourceInterface> By name, in the order of their names
   *
   * @throws \LogicException when two resources have the same name or a name is not valid
   */
  public function all(): array
  {
    if (null === $this->resources)
    {
      $resources = [];
      foreach ($this->taggedResources as $resource)
      {
        $name = $resource->getName();
        if (1 !== preg_match(ApiResourceInterface::NAME_PATTERN, $name))
        {
          throw new \LogicException(\sprintf('The name "%s" of the API resource %s must contain only lowercase letters, digits, "_" and "-".', $name, $resource::class));
        }
        if (isset($resources[$name]))
        {
          throw new \LogicException(\sprintf('The API resources %s and %s have the same name "%s".', $resources[$name]::class, $resource::class, $name));
        }
        $resources[$name] = $resource;
      }
      ksort($resources);
      $this->resources = $resources;
    }

    return $this->resources;
  }
}
