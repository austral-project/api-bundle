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

namespace Austral\ApiBundle\Context;

use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Austral Api Context.
 *
 * What a request of the API asks for, given to the resources: the request, the language (?language=, the language of
 * the request otherwise), the domain asked for (?domain=, as given: the bridge of domain-bundle reads it) and the
 * preview (a token with the right of preview, or a request of the explorer of the admin: the content not published yet
 * is shown). The context initializers apply it to the
 * services of the site before the resources read (ApiContextInitializerInterface).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiContext
{
  /**
   * Query parameter of the language.
   */
  public const string PARAMETER_LANGUAGE = 'language';

  /**
   * Query parameter of the domain.
   */
  public const string PARAMETER_DOMAIN = 'domain';

  /**
   * ApiContext constructor
   *
   * @param Request                $request
   * @param string|null            $requestedLanguage The language asked for (?language=), null when none is asked
   * @param string|null            $domain            The domain asked for (?domain=), as given, null when none is asked
   * @param ApiTokenInterface|null $token             The valid token of the request
   * @param bool                   $preview           Whether the content not published yet is shown without token (the explorer of the admin)
   */
  public function __construct(
    private Request $request,
    private ?string $requestedLanguage = null,
    private ?string $domain = null,
    private ?ApiTokenInterface $token = null,
    private bool $preview = false,
  ) {
  }

  /**
   * fromRequest
   * The context of a request: its parameters ?language= and ?domain= (queryString()).
   *
   * @param Request                $request
   * @param ApiTokenInterface|null $token   The valid token of the request
   * @param bool                   $preview Whether the content not published yet is shown without token
   *
   * @return self
   */
  public static function fromRequest(Request $request, ?ApiTokenInterface $token = null, bool $preview = false): self
  {
    return new self($request, self::queryString($request, self::PARAMETER_LANGUAGE), self::queryString($request, self::PARAMETER_DOMAIN), $token, $preview);
  }

  /**
   * getRequest
   *
   * @return Request
   */
  public function getRequest(): Request
  {
    return $this->request;
  }

  /**
   * getLanguage
   * The language asked for, the language of the request otherwise.
   *
   * @return string
   */
  public function getLanguage(): string
  {
    return $this->requestedLanguage ?? $this->request->getLocale();
  }

  /**
   * getRequestedLanguage
   *
   * @return string|null The language asked for (?language=), null when none is asked
   */
  public function getRequestedLanguage(): ?string
  {
    return $this->requestedLanguage;
  }

  /**
   * getDomain
   *
   * @return string|null The domain asked for (?domain=), as given, null when none is asked
   */
  public function getDomain(): ?string
  {
    return $this->domain;
  }

  /**
   * getToken
   *
   * @return ApiTokenInterface|null The valid token of the request
   */
  public function getToken(): ?ApiTokenInterface
  {
    return $this->token;
  }

  /**
   * isPreview
   * Whether the token of the request has the right of preview: the content not published yet (drafts) is shown.
   *
   * @return bool
   */
  public function isPreview(): bool
  {
    return $this->preview || true === $this->token?->isPreview();
  }

  /**
   * getQuery
   * A query parameter of the request (queryString()).
   *
   * @param string $name
   *
   * @return string|null
   */
  public function getQuery(string $name): ?string
  {
    return self::queryString($this->request, $name);
  }

  /**
   * queryString
   * A query parameter of a request as a string, the spaces around it removed; null when it is not given, not a
   * string or empty.
   *
   * @param Request $request
   * @param string  $name
   *
   * @return string|null
   */
  public static function queryString(Request $request, string $name): ?string
  {
    $value = $request->query->all()[$name] ?? null;
    $value = \is_string($value) ? trim($value) : '';

    return '' !== $value ? $value : null;
  }
}
