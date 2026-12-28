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

namespace Austral\ApiBundle\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Api Path.
 *
 * The path of the API (austral_api.path): a request is a request of the API when its path is this path or starts with
 * it followed by "/" (every version included).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiPath
{
  /**
   * Segment of the version of the routes, after the path.
   */
  public const string VERSION = 'v1';

  /**
   * ApiPath constructor
   *
   * @param string $path Path of the API (/api)
   */
  public function __construct(
    private string $path,
  ) {
  }

  /**
   * getPath
   *
   * @return string
   */
  public function getPath(): string
  {
    return $this->path;
  }

  /**
   * getVersionPath
   * The path of the routes of the current version (/api/v1).
   *
   * @return string
   */
  public function getVersionPath(): string
  {
    return $this->path.'/'.self::VERSION;
  }

  /**
   * matches
   *
   * @param Request $request
   *
   * @return bool
   */
  public function matches(Request $request): bool
  {
    $pathInfo = $request->getPathInfo();

    return $pathInfo === $this->path || str_starts_with($pathInfo, $this->path.'/');
  }
}
