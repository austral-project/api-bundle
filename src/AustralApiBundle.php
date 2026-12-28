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

namespace Austral\ApiBundle;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Austral Api Bundle.
 *
 * Read-only JSON API of the content of the site, for a front-end built with Next.js or Nuxt: the resources of the
 * bundles (pages, tree, config, redirections, domains) and of the application, their OpenAPI description, the preview
 * tokens and the webhooks. Its resources follow the structure recommended by Symfony, at the root of the package:
 * config/, templates/ and translations/.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class AustralApiBundle extends Bundle
{
  /**
   * {@inheritDoc}
   */
  public function getPath(): string
  {
    // Modern structure: config/, templates/ and translations/ are at the root of the bundle
    return \dirname(__DIR__);
  }
}
