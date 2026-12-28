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
 * Austral Preview Token Resolver.
 *
 * The preview token of a request of the API: the header "Authorization: Bearer <token>". Without the header, the
 * request is public (null). A header that is not a well-formed token, or a token unknown, revoked or expired, is
 * refused (401): a front-end that believes it previews never gets the public content in silence. The date of the last
 * use is saved at most once a minute.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class PreviewTokenResolver
{
  /**
   * Seconds between two saves of the date of the last use.
   */
  public const int LAST_USE_DELAY = 60;

  /**
   * Scheme of the header Authorization.
   */
  public const string SCHEME = 'Bearer';

  /**
   * PreviewTokenResolver constructor
   *
   * @param ApiTokenEntityManager $tokens
   * @param ApiTokenGenerator     $generator
   * @param ApiTokenIssuer        $issuer
   */
  public function __construct(
    private readonly ApiTokenEntityManager $tokens,
    private readonly ApiTokenGenerator $generator,
    private readonly ApiTokenIssuer $issuer,
  ) {
  }

  /**
   * resolve
   *
   * @param Request $request
   *
   * @return ApiTokenInterface|null The token of the request, null without the header Authorization
   *
   * @throws UnauthorizedHttpException when the header is not a valid token
   */
  public function resolve(Request $request): ?ApiTokenInterface
  {
    $header = $request->headers->get('Authorization');
    if (null === $header || '' === trim($header))
    {
      return null;
    }
    $value = 1 === preg_match('/^'.self::SCHEME.'\s+(\S+)$/iD', trim($header), $matches) ? $matches[1] : '';
    $now = $this->issuer->now();
    $token = $this->generator->isWellFormed($value) ? $this->tokens->getRepository()?->retrieveByHash($this->generator->hash($value)) : null;
    if (null === $token || !$token->isValid($now))
    {
      throw new UnauthorizedHttpException(self::SCHEME, 'Invalid preview token.');
    }
    if (null === $token->getLastUsedAt() || $token->getLastUsedAt()->getTimestamp() + self::LAST_USE_DELAY <= $now->getTimestamp())
    {
      $token->setLastUsedAt($now);
      $this->tokens->update($token);
    }

    return $token;
  }
}
