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

namespace Austral\ApiBundle\Normalizer;

use Austral\ApiBundle\Context\ApiContext;

/**
 * Austral Api Normalizer.
 *
 * The data of an object given by a resource, completed by the extensions that support it (tag
 * austral_api.normalizer_extension). A resource calls it with the data it builds itself.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiNormalizer
{
  /**
   * ApiNormalizer constructor
   *
   * @param iterable<ApiNormalizerExtensionInterface> $extensions
   */
  public function __construct(
    private readonly iterable $extensions = [],
  ) {
  }

  /**
   * normalize
   *
   * @param object               $object
   * @param array<string, mixed> $data    The data of the object built by the resource
   * @param ApiContext           $context
   *
   * @return array<string, mixed>
   */
  public function normalize(object $object, array $data, ApiContext $context): array
  {
    foreach ($this->extensions as $extension)
    {
      if ($extension->supports($object, $context))
      {
        $data = $extension->extend($object, $data, $context);
      }
    }

    return $data;
  }
}
