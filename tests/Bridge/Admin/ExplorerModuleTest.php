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

use Austral\AdminBundle\Module\ContentLanguages;
use Austral\AdminBundle\Module\ContentLanguageScopeInterface;
use Austral\AdminBundle\Module\ModuleRegistry;
use Austral\AdminBundle\Security\ModuleRoles;
use Austral\ApiBundle\Bridge\Admin\ApiExplorer;
use Austral\ApiBundle\Bridge\Admin\ApiExplorerAdmin;
use Austral\ApiBundle\Bridge\Admin\ApiExplorerScope;
use Austral\ApiBundle\Bridge\Admin\Listener\NoStoreListener;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use Austral\ApiBundle\Tests\Fixtures\Security\User;
use Austral\HttpBundle\Services\HttpRequest;
use Austral\SecurityBundle\Entity\Interfaces\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The page module "Explore the API": its entries, a try on the published content and on the drafts without token, the
 * answer shown once, the file of the description, the roles and the CSRF token.
 */
#[CoversClass(ApiExplorer::class)]
#[CoversClass(ApiExplorerAdmin::class)]
#[CoversClass(ApiExplorerScope::class)]
#[CoversClass(NoStoreListener::class)]
final class ExplorerModuleTest extends ApiTestCase
{
  /**
   * URL of the module.
   */
  private const string PAGE = '/austral-admin/api/explorer';

  /**
   * {@inheritDoc}
   */
  public static function apiConfig(): array
  {
    return [];
  }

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
    $definition = $this->service(ModuleRegistry::class)->get('api/explorer');

    self::assertSame(ApiExplorerAdmin::class, $definition->getAdminId());
    self::assertSame(['ROLE_API_EXPLORER', 'ROLE_API_EXPLORER_CALL', 'ROLE_API_EXPLORER_PREVIEW', 'ROLE_API_EXPLORER_DESCRIPTION'], array_keys(ModuleRoles::roles($definition)), 'The drafts have their own role.');
  }

  public function testTheEntries(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE);

    self::assertResponseIsSuccessful();
    $entries = $crawler->filter('nav[aria-labelledby="austral-api-explorer-entries"] a[href*="entry="]');
    self::assertSame(['/articles', '/articles/{id}', '/context'], $entries->each(static function (Crawler $link): string {
      parse_str((string) parse_url((string) $link->attr('href'), \PHP_URL_QUERY), $query);

      return \is_string($query['entry'] ?? null) ? $query['entry'] : '';
    }), 'The resources of the application, without anything to declare.');
    self::assertSame('page', $entries->first()->attr('aria-current'));
    self::assertCount(1, $crawler->filter('[name="p[search]"]'), 'The parameter of the resource.');
    self::assertCount(1, $crawler->filter('[name="p[language]"]'));
    self::assertCount(0, $crawler->filter('[name="p[language]"][required]'), 'Empty by default: required, it would block the form in the browser.');
    self::assertStringContainsString("-H 'Authorization: Bearer <token>'", (string) $crawler->filter('[data-clipboard-value^="curl"]')->attr('data-clipboard-value'));
    self::assertCount(0, $crawler->filter('#austral-api-explorer-response'));

    $this->client->request('GET', self::PAGE, ['entry' => '/unknown', 'p' => ['search' => ['a']]]);
    self::assertResponseIsSuccessful();
  }

  public function testATryOnThePublishedContentAndOnTheDrafts(): void
  {
    $this->login('root');
    $form = $this->client->request('GET', self::PAGE, ['entry' => '/articles'])->filter('#austral-api-explorer-form')->form();

    $this->client->submit($form);

    self::assertResponseStatusCodeSame(303);
    $crawler = $this->client->followRedirect();
    $body = $crawler->filter('section[aria-labelledby="austral-api-explorer-response"] pre')->text(normalizeWhitespace: false);
    self::assertSame(['1'], array_column(json_decode($body, true)['data'] ?? [], 'id'), 'Without the drafts.');
    self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));

    $crawler = $this->client->request('GET', self::PAGE, ['entry' => '/articles']);
    self::assertCount(0, $crawler->filter('#austral-api-explorer-response'), 'The answer is shown once.');

    $this->client->request('POST', self::PAGE.'/preview', ['_token' => $form->getPhpValues()['_token'], 'entry' => '/articles/{id}', 'p' => ['id' => '2', 'unknown' => 'a']]);

    self::assertResponseRedirects(self::PAGE.'?entry=/articles/%7Bid%7D&p%5Bid%5D=2', 303);
    $body = $this->client->followRedirect()->filter('section[aria-labelledby="austral-api-explorer-response"] pre')->text(normalizeWhitespace: false);
    self::assertSame('Storybook', json_decode($body, true)['data']['title'] ?? null, 'A draft.');

    $this->client->request('POST', self::PAGE.'/call', ['_token' => $form->getPhpValues()['_token'], 'entry' => '/articles/{id}', 'p' => ['id' => '2']]);

    $body = $this->client->followRedirect()->filter('section[aria-labelledby="austral-api-explorer-response"] pre')->text(normalizeWhitespace: false);
    self::assertSame(['status' => 404, 'error' => 'not_found'], json_decode($body, true), 'The error of the API.');
  }

  public function testAUserReadsOnlyHisLanguages(): void
  {
    $scope = $this->createStub(ContentLanguageScopeInterface::class);
    $scope->method('languages')->willReturn(['en']);
    static::getContainer()->set(ApiExplorerScope::class, new ApiExplorerScope(new ContentLanguages(['en', 'fr'], [$scope]), $this->service(HttpRequest::class)));
    $this->login('root');
    $token = $this->client->request('GET', self::PAGE)->filter('#austral-api-explorer-form [name="_token"]')->attr('value');

    foreach (['call' => 'fr', 'preview' => 'fr'] as $action => $language)
    {
      $this->client->request('POST', self::PAGE.'/'.$action, ['_token' => $token, 'entry' => '/articles', 'p' => ['language' => $language]]);
      $body = $this->client->followRedirect()->filter('section[aria-labelledby="austral-api-explorer-response"] pre')->text(normalizeWhitespace: false);
      self::assertSame(['status' => 404, 'error' => 'not_found'], json_decode($body, true));
    }
    $this->client->request('POST', self::PAGE.'/call', ['_token' => $token, 'entry' => '/articles', 'p' => ['language' => 'en']]);
    $body = $this->client->followRedirect()->filter('section[aria-labelledby="austral-api-explorer-response"] pre')->text(normalizeWhitespace: false);
    self::assertArrayHasKey('data', json_decode($body, true));
  }

  public function testTheValuesAreEscaped(): void
  {
    $this->login('root');

    $crawler = $this->client->request('GET', self::PAGE, ['entry' => '/articles', 'p' => ['search' => '"><script>alert(1)</script>\' ; ls']]);

    self::assertStringNotContainsString('<script>alert(1)', (string) $this->client->getResponse()->getContent());
    $curl = (string) $crawler->filter('[data-clipboard-value^="curl"]')->attr('data-clipboard-value');
    self::assertSame(4, substr_count($curl, "'"), 'A value does not leave the quotes of the command.');
  }

  public function testTheFileOfTheDescription(): void
  {
    $this->login('root');

    $this->client->request('GET', self::PAGE.'/description');

    self::assertResponseIsSuccessful();
    self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=openapi.json');
    self::assertSame('3.1.0', $this->json()['openapi']);
  }

  public function testATryNeedsAPostTheCsrfTokenAndTheRoles(): void
  {
    $this->login('root');
    foreach (['call', 'preview'] as $action)
    {
      $this->client->request('GET', self::PAGE.'/'.$action, ['entry' => '/articles']);
      self::assertResponseRedirects(self::PAGE, 303);
      $this->client->request('POST', self::PAGE.'/'.$action, ['entry' => '/articles']);
      self::assertResponseStatusCodeSame(403);
    }

    $this->login('visitor');
    foreach (['', '/call', '/preview', '/description'] as $action)
    {
      $this->client->request('GET', self::PAGE.$action);
      self::assertResponseStatusCodeSame(403, $action);
    }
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
