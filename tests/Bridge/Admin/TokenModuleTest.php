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

namespace Austral\ApiBundle\Tests\Bridge\Admin;

use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\ApiBundle\Bridge\Admin\ApiTokenAdmin;
use Austral\ApiBundle\Bridge\Admin\Listener\NoStoreListener;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use Austral\ApiBundle\Tests\Fixtures\Security\User;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The module api/tokens of the admin: the list of the tokens (never a token nor its hash), the creation (the token
 * shown once, not stored), the revocation; the CSRF token of the admin, a GET changes nothing, an administrator without
 * the roles of the module is refused.
 */
#[CoversClass(ApiTokenAdmin::class)]
#[CoversClass(NoStoreListener::class)]
final class TokenModuleTest extends ApiTestCase
{
  /**
   * URL of the module.
   */
  private const string LIST = '/austral-admin/api/tokens';

  /**
   * {@inheritDoc}
   */
  public static function withAdmin(): bool
  {
    return true;
  }

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    parent::setUp();
    foreach (['root' => UserInterface::USER_TYPE_ROOT, 'visitor' => UserInterface::USER_TYPE_ADMIN] as $username => $type)
    {
      $user = new User();
      $user->setUsername($username)->setEmail("{$username}@austral.dev")->setIsActive(true)->setTypeUser($type)->setLanguage('en');
      $user->setPassword('secret');
      $this->doctrine()->persist($user);
    }
    $this->doctrine()->flush();
  }

  public function testTheModule(): void
  {
    $definition = $this->service(ModuleRegistry::class)->get('api/tokens');

    self::assertSame(ApiTokenAdmin::class, $definition->getAdminId());
    self::assertSame(['index', 'generate', 'revoke'], array_keys($definition->getActions()));
    self::assertSame(['ROLE_API_TOKENS', 'ROLE_API_TOKENS_GENERATE', 'ROLE_API_TOKENS_REVOKE'], array_keys(ModuleRoles::roles($definition)), 'Only a root user has them until a group gets them.');
  }

  public function testCreateAndRevokeAToken(): void
  {
    $existing = $this->token('Preview of Austral Docs');
    $this->login('root');

    $crawler = $this->client->request('GET', self::LIST);

    self::assertResponseIsSuccessful();
    $html = (string) $this->client->getResponse()->getContent();
    self::assertStringContainsString('Preview of Austral Docs', $html);
    self::assertStringContainsString($existing->entity->getTokenPrefix().'…', $html);
    self::assertStringNotContainsString($existing->token, $html);
    self::assertStringNotContainsString($existing->entity->getTokenHash(), $html);
    $form = $crawler->filter('form#austral-api-token-create')->form(['name' => 'Preview of Storybook', 'content' => 'preview', 'days' => '30']);

    $this->client->submit($form);

    self::assertResponseIsSuccessful();
    $html = (string) $this->client->getResponse()->getContent();
    self::assertSame(1, preg_match('/austral_api_[0-9a-f]{64}/', $html, $matches), 'The token is shown once.');
    $cacheControl = (string) $this->client->getResponse()->headers->get('Cache-Control');
    self::assertStringContainsString('no-store', $cacheControl);
    $created = $this->doctrine()->getRepository(ApiTokenInterface::class)->findOneBy(['tokenHash' => hash('sha256', $matches[0] ?? '')]);
    self::assertInstanceOf(ApiTokenInterface::class, $created);
    self::assertSame('Preview of Storybook', $created->getName());
    self::assertTrue($created->isPreview(), 'The right chosen in the form.');

    $crawler = $this->client->request('GET', self::LIST);
    $revoke = $crawler->filter('form[action$="/api/tokens/revoke"]')->reduce(static fn ($form): bool => $created->getId() === $form->filter('input[name="id"]')->attr('value'))->form();

    $this->client->submit($revoke);

    self::assertResponseRedirects(self::LIST, 303);
    $this->doctrine()->clear();
    $revoked = $this->doctrine()->find(ApiTokenInterface::class, $created->getId());
    self::assertInstanceOf(ApiTokenInterface::class, $revoked);
    self::assertNotNull($revoked->getRevokedAt());
    $other = $this->doctrine()->find(ApiTokenInterface::class, $existing->entity->getId());
    self::assertNull($other?->getRevokedAt());
  }

  public function testTheValuesAreChecked(): void
  {
    $this->login('root');
    $crawler = $this->client->request('GET', self::LIST);

    foreach ([['name' => ' ', 'days' => '30'], ['name' => 'Demo', 'days' => '0'], ['name' => 'Demo', 'days' => '400'], ['name' => 'Demo', 'days' => '1e2']] as $values)
    {
      $this->client->submit($crawler->filter('form#austral-api-token-create')->form($values));

      self::assertResponseRedirects(self::LIST, 303);
    }
    self::assertSame([], $this->doctrine()->getRepository(ApiTokenInterface::class)->findAll());
  }

  public function testTheActionsNeedAPostAndTheCsrfToken(): void
  {
    $token = $this->token();
    $this->login('root');

    $this->client->request('GET', self::LIST.'/generate');
    self::assertResponseRedirects(self::LIST, 303);
    $this->client->request('GET', self::LIST.'/revoke');
    self::assertResponseRedirects(self::LIST, 303);
    $this->client->request('POST', self::LIST.'/generate', ['name' => 'Demo', 'days' => '30']);
    self::assertResponseStatusCodeSame(403);
    $this->client->request('POST', self::LIST.'/revoke', ['id' => $token->entity->getId()]);
    self::assertResponseStatusCodeSame(403);

    self::assertCount(1, $this->doctrine()->getRepository(ApiTokenInterface::class)->findAll());
    self::assertNull($token->entity->getRevokedAt());
  }

  public function testAnAdministratorWithoutTheRolesIsRefused(): void
  {
    $this->login('visitor');

    $this->client->request('GET', self::LIST);

    self::assertResponseStatusCodeSame(403);
  }

  /**
   * login
   *
   * @param string $username
   *
   * @return void
   */
  private function login(string $username): void
  {
    $user = $this->doctrine()->getRepository(User::class)->findOneBy(['username' => $username]);
    self::assertInstanceOf(User::class, $user);
    $this->client->loginUser($user, 'austral_admin');
  }
}
