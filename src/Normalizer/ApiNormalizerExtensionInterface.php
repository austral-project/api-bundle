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
 * Austral Api Normalizer Extension Interface.
 *
 * Adds data to an object given by a resource (ApiNormalizer): the blocks of content-block-bundle, the SEO of
 * seo-bundle, the images of entity-file-bundle... A service tagged "austral_api.normalizer_extension" (automatic for
 * the classes of the application that implement it); the priority of the tag orders them, the highest first.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ApiNormalizerExtensionInterface
{
  /**
   * supports
   *
   * @param object     $object
   * @param ApiContext $context
   *
   * @return bool
   */
  public function supports(object $object, ApiContext $context): bool;

  /**
   * extend
   *
   * @param object               $object
   * @param array<string, mixed> $data    The data of the object, as given by the resource and the extensions before
   * @param ApiContext           $context
   *
   * @return array<string, mixed> The data with the additions of the extension
   */
  public function extend(object $object, array $data, ApiContext $context): array;
}
