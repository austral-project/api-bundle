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

namespace Austral\ApiBundle\Bridge\Admin;

use Austral\AdminBundle\Admin\Admin;
use Austral\AdminBundle\Event\PageAdminEvent;
use Austral\AdminBundle\Page\FormPage;
use Austral\AdminBundle\Routing\AdminUrlGenerator;
use Austral\AdminBundle\Security\CsrfGuard;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\EntityManager\ApiTokenEntityManager;
use Austral\ApiBundle\Http\ApiPath;
use Austral\ApiBundle\Security\ApiTokenIssuer;
use Random\RandomException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Api Token Admin.
 *
 * Page module api/tokens of admin-bundle: the tokens of the API (src/Bridge/Admin/austral_admin.yaml).
 * - index: the form of a new token (name, content shown, days) and the tokens, the last created first (name, prefix, content, dates, state);
 *   never the token nor its hash;
 * - generate: creates a token (POST, CSRF token of the admin, ApiTokenIssuer) and shows it once: the page is the
 *   response of the POST itself, not stored (Cache-Control: no-store, NoStoreListener); a wrong name or number of days
 *   goes back to the list with an error;
 * - revoke: revokes a token (POST, CSRF token of the admin, its id in the field "id"), confirmed in the page.
 * A GET of an action goes back to the list: it changes nothing.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ApiTokenAdmin extends Admin
{
  /**
   * Template of the list of the tokens.
   */
  public const string TEMPLATE_INDEX = '@AustralApi/admin/tokens.html.twig';

  /**
   * Template of a token just created.
   */
  public const string TEMPLATE_CREATED = '@AustralApi/admin/token-created.html.twig';

  /**
   * Attribute of a request whose response is not stored (NoStoreListener).
   */
  public const string ATTRIBUTE_NO_STORE = '_austral_api_no_store';

  /**
   * Value of the field "content" of a token of the published content.
   */
  public const string CONTENT_PUBLISHED = 'published';

  /**
   * Value of the field "content" of a token that also shows the content not published yet.
   */
  public const string CONTENT_PREVIEW = 'preview';

  /**
   * Format of the dates of the page.
   */
  public const string DATE_FORMAT = 'Y-m-d H:i';

  /**
   * ApiTokenAdmin constructor
   *
   * @param ApiTokenEntityManager $tokens
   * @param ApiTokenIssuer        $issuer
   * @param CsrfGuard             $csrf
   * @param AdminUrlGenerator     $urls
   * @param ApiPath               $path
   */
  public function __construct(
    private readonly ApiTokenEntityManager $tokens,
    private readonly ApiTokenIssuer $issuer,
    private readonly CsrfGuard $csrf,
    private readonly AdminUrlGenerator $urls,
    private readonly ApiPath $path,
  ) {
  }

  /**
   * index
   * The form of a new token and the tokens.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   */
  public function index(PageAdminEvent $event): void
  {
    $now = $this->issuer->now();
    $event->setTemplate(self::TEMPLATE_INDEX)->addVars(['austral_api_tokens' => [
      'tokens' => array_map(fn (ApiTokenInterface $token): array => [
        'id' => $token->getId(),
        'name' => $token->getName(),
        'prefix' => $token->getTokenPrefix(),
        'preview' => $token->isPreview(),
        'createdAt' => $token->getCreatedAt(),
        'expiresAt' => $token->getExpiresAt(),
        'lastUsedAt' => $token->getLastUsedAt(),
        'revokedAt' => $token->getRevokedAt(),
        'state' => $this->issuer->state($token, $now),
      ], $this->tokens->getRepository()?->selectAllTokens() ?? []),
      'default_days' => ApiTokenIssuer::DEFAULT_DAYS,
      'max_days' => ApiTokenIssuer::MAX_DAYS,
      'name_max_length' => ApiTokenIssuer::NAME_MAX_LENGTH,
      'date_format' => self::DATE_FORMAT,
    ]]);
  }

  /**
   * generate
   * Creates a token and shows it once.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException without a valid CSRF token
   * @throws RandomException           when no source of randomness is available
   */
  public function generate(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      $event->setResponse($this->backToList($event));

      return;
    }
    $this->csrf->check($request);
    $name = trim($request->request->getString('name'));
    $days = $request->request->getString('days');
    if (!ApiTokenIssuer::isValidName($name))
    {
      $event->setResponse($this->backToList($event, 'error', 'api.tokens.flash.invalid_name'));

      return;
    }
    if (1 !== preg_match('/^[1-9]\d{0,5}$/D', $days) || !ApiTokenIssuer::isValidDays((int) $days))
    {
      $event->setResponse($this->backToList($event, 'error', 'api.tokens.flash.invalid_days'));

      return;
    }

    $issued = $this->issuer->issue($name, (int) $days, self::CONTENT_PREVIEW === $request->request->getString('content'));
    // The token is in this response only: neither the browser nor a proxy keeps it
    $request->attributes->set(self::ATTRIBUTE_NO_STORE, true);
    $event->setTemplate(self::TEMPLATE_CREATED)->addVars(['austral_api_token' => [
      'token' => $issued->token,
      'name' => $issued->entity->getName(),
      'preview' => $issued->entity->isPreview(),
      'expires_at' => $issued->entity->getExpiresAt(),
      'api_url' => $request->getSchemeAndHttpHost().$request->getBasePath().$this->path->getVersionPath(),
      'list_url' => $this->urls->module($event->getModule()),
    ]]);
  }

  /**
   * revoke
   * Revokes a token.
   *
   * @param PageAdminEvent $event
   *
   * @return void
   *
   * @throws AccessDeniedHttpException without a valid CSRF token
   * @throws NotFoundHttpException     when there is no token with this id
   */
  public function revoke(PageAdminEvent $event): void
  {
    $request = $event->getRequest();
    if (!$request->isMethod('POST'))
    {
      $event->setResponse($this->backToList($event));

      return;
    }
    $this->csrf->check($request);
    $id = $request->request->getString('id');
    $token = '' !== $id ? $this->tokens->retrieveById($id) : null;
    if (!$token instanceof ApiTokenInterface)
    {
      throw new NotFoundHttpException('No API token with this id.');
    }
    $this->issuer->revoke($token);
    $event->setResponse($this->backToList($event, 'success', 'api.tokens.flash.revoked'));
  }

  /**
   * backToList
   * Back to the list of the tokens, with a message (a translation key, never a token).
   *
   * @param PageAdminEvent $event
   * @param string|null    $type    success or error, null without message
   * @param string|null    $message Translation key (domain austral)
   *
   * @return RedirectResponse
   */
  private function backToList(PageAdminEvent $event, ?string $type = null, ?string $message = null): RedirectResponse
  {
    if (null !== $type && null !== $message)
    {
      FormPage::flash($event->getRequest(), $type, $message);
    }

    return new RedirectResponse($this->urls->module($event->getModule()), Response::HTTP_SEE_OTHER);
  }
}
