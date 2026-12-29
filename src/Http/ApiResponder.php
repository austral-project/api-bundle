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

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Austral Api Responder.
 *
 * The responses of the API:
 * - the data: {"data": ...}, with an ETag (SHA-256 of the JSON) and 304 when If-None-Match has it; public
 *   (Cache-Control: public, max-age=<austral_api.cache.max_age>, s-maxage=<austral_api.cache.shared_max_age>), or
 *   private with a token (max-age=<austral_api.cache.max_age>), not stored with the right of preview; Vary: Origin, Authorization;
 * - the errors: {"status": 404, "error": "not_found"}, never a trace nor a message, not stored.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiResponder
{
  /**
   * Flags of the encoding of the JSON.
   */
  public const int JSON_FLAGS = \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION;

  /**
   * Code of the error of an exception that is not an HTTP exception, or of an HTTP error 500.
   */
  public const string ERROR_INTERNAL = 'internal_error';

  /**
   * ApiResponder constructor
   *
   * @param int $maxAge       austral_api.cache.max_age
   * @param int $sharedMaxAge austral_api.cache.shared_max_age
   */
  public function __construct(
    private int $maxAge = 0,
    private int $sharedMaxAge = 300,
  ) {
  }

  /**
   * data
   * The data under "data" (json()).
   *
   * @param Request $request
   * @param mixed   $data
   * @param bool    $private Whether the request has a token: no shared cache stores the response
   * @param bool    $preview Whether the content not published yet is shown: not stored
   *
   * @return Response 200, or 304 when the client has it already
   *
   * @throws \JsonException when the data cannot be encoded
   */
  public function data(Request $request, mixed $data, bool $private = false, bool $preview = false): Response
  {
    return $this->json($request, ['data' => $data], $private, $preview);
  }

  /**
   * json
   * A document of the API (the data, the OpenAPI description) with its ETag and its cache.
   *
   * @param Request              $request
   * @param array<string, mixed> $document
   * @param bool                 $private  Whether the request has a token: no shared cache stores the response
   * @param bool                 $preview  Whether the content not published yet is shown: not stored
   *
   * @return Response 200, or 304 when the client has it already
   *
   * @throws \JsonException when the document cannot be encoded
   */
  public function json(Request $request, array $document, bool $private = false, bool $preview = false): Response
  {
    $json = json_encode($document, self::JSON_FLAGS);
    $response = new JsonResponse($json, Response::HTTP_OK, [], true);
    $response->setEtag(hash('sha256', $json));
    if ($preview)
    {
      $response->setPrivate();
      $response->headers->addCacheControlDirective('no-store');
    }
    elseif ($private)
    {
      $response->setPrivate();
      $response->setMaxAge($this->maxAge);
    }
    else
    {
      $response->setPublic();
      $response->setMaxAge($this->maxAge);
      $response->setSharedMaxAge($this->sharedMaxAge);
    }
    $response->setVary(['Origin', 'Authorization']);
    $response->isNotModified($request);

    return $response;
  }

  /**
   * error
   *
   * @param int                   $status
   * @param array<string, string> $headers Headers of the error (WWW-Authenticate, Allow...)
   *
   * @return JsonResponse
   */
  public function error(int $status, array $headers = []): JsonResponse
  {
    $response = new JsonResponse(['status' => $status, 'error' => self::errorCode($status)], $status, $headers);
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');

    return $response;
  }

  /**
   * errorCode
   * The code of an error: the text of its status in snake case (404: not_found, 401: unauthorized), internal_error
   * for 500 and an unknown status.
   *
   * @param int $status
   *
   * @return string
   */
  public static function errorCode(int $status): string
  {
    $text = Response::$statusTexts[$status] ?? null;
    if (Response::HTTP_INTERNAL_SERVER_ERROR === $status || null === $text)
    {
      return self::ERROR_INTERNAL;
    }

    return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($text)), '_');
  }
}
