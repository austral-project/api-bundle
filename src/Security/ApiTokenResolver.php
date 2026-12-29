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

namespace Austral\ApiBundle\Security;

use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\EntityManager\ApiTokenEntityManager;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

/**
 * Austral Api Token Resolver.
 *
 * The token of a request of the API: the header "Authorization: Bearer <token>". Without the header, the
 * request is refused (401) with the access ACCESS_TOKEN (austral_api.access, by default), public (null) with
 * ACCESS_PUBLIC. A header that is not a well-formed token, or a token unknown, revoked or expired, is always refused
 * (401): a front-end that believes it previews never gets the public content in silence. The date of the last use is
 * saved at most once a minute.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiTokenResolver
{
  /**
   * Access of the API: every request needs a token.
   */
  public const string ACCESS_TOKEN = 'token';

  /**
   * Access of the API: the published content is public.
   */
  public const string ACCESS_PUBLIC = 'public';

  /**
   * Seconds between two saves of the date of the last use.
   */
  public const int LAST_USE_DELAY = 60;

  /**
   * Scheme of the header Authorization.
   */
  public const string SCHEME = 'Bearer';

  /**
   * ApiTokenResolver constructor
   *
   * @param ApiTokenEntityManager $tokens
   * @param ApiTokenGenerator     $generator
   * @param ApiTokenIssuer        $issuer
   * @param string                $access    austral_api.access (ACCESS_TOKEN or ACCESS_PUBLIC)
   */
  public function __construct(
    private readonly ApiTokenEntityManager $tokens,
    private readonly ApiTokenGenerator $generator,
    private readonly ApiTokenIssuer $issuer,
    private readonly string $access = self::ACCESS_TOKEN,
  ) {
  }

  /**
   * resolve
   *
   * @param Request $request
   *
   * @return ApiTokenInterface|null The token of the request, null without the header Authorization (public access only)
   *
   * @throws UnauthorizedHttpException when the header is not a valid token, or without it when the API is not public
   */
  public function resolve(Request $request): ?ApiTokenInterface
  {
    $header = $request->headers->get('Authorization');
    if (null === $header || '' === trim($header))
    {
      if (self::ACCESS_PUBLIC !== $this->access)
      {
        throw new UnauthorizedHttpException(self::SCHEME, 'An API token is required.');
      }

      return null;
    }
    $value = 1 === preg_match('/^'.self::SCHEME.'\s+(\S+)$/iD', trim($header), $matches) ? $matches[1] : '';
    $now = $this->issuer->now();
    $token = $this->generator->isWellFormed($value) ? $this->tokens->getRepository()?->retrieveByHash($this->generator->hash($value)) : null;
    if (null === $token || !$token->isValid($now))
    {
      throw new UnauthorizedHttpException(self::SCHEME, 'Invalid API token.');
    }
    if (null === $token->getLastUsedAt() || $token->getLastUsedAt()->getTimestamp() + self::LAST_USE_DELAY <= $now->getTimestamp())
    {
      $token->setLastUsedAt($now);
      $this->tokens->update($token);
    }

    return $token;
  }
}
