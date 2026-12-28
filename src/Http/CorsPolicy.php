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
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Cors Policy.
 *
 * The CORS of the API (austral_api.cors.origins): the origins allowed exactly, none by default (no CORS). A request
 * from an allowed origin gets Access-Control-Allow-Origin with its origin, on every response of the API (errors and
 * maintenance included); a preflight request (OPTIONS) also gets the methods, the headers and the duration of the
 * preflight.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class CorsPolicy
{
  /**
   * Methods of the API.
   */
  public const string ALLOW_METHODS = 'GET, OPTIONS';

  /**
   * Headers a front-end can send.
   */
  public const string ALLOW_HEADERS = 'Authorization, Content-Type, If-None-Match';

  /**
   * Seconds a browser keeps a preflight.
   */
  public const int MAX_AGE = 600;

  /**
   * CorsPolicy constructor
   *
   * @param list<string> $origins Origins allowed (scheme, host and port)
   */
  public function __construct(
    private array $origins = [],
  ) {
  }

  /**
   * allowedOrigin
   *
   * @param Request $request
   *
   * @return string|null The origin of the request when it is allowed, null otherwise
   */
  public function allowedOrigin(Request $request): ?string
  {
    $origin = $request->headers->get('Origin');

    return null !== $origin && \in_array($origin, $this->origins, true) ? $origin : null;
  }

  /**
   * apply
   * The headers of CORS of a response of the API: the origin when it is allowed (always Vary: Origin when CORS is
   * configured, the response depends on it), and the headers of a preflight.
   *
   * @param Request  $request
   * @param Response $response
   * @param bool     $preflight
   *
   * @return void
   */
  public function apply(Request $request, Response $response, bool $preflight = false): void
  {
    if ([] === $this->origins)
    {
      return;
    }
    if (!\in_array('Origin', $response->getVary(), true))
    {
      $response->setVary('Origin', false);
    }
    $origin = $this->allowedOrigin($request);
    if (null === $origin)
    {
      return;
    }
    $response->headers->set('Access-Control-Allow-Origin', $origin);
    if ($preflight)
    {
      $response->headers->set('Access-Control-Allow-Methods', self::ALLOW_METHODS);
      $response->headers->set('Access-Control-Allow-Headers', self::ALLOW_HEADERS);
      $response->headers->set('Access-Control-Max-Age', (string) self::MAX_AGE);
    }
  }
}
