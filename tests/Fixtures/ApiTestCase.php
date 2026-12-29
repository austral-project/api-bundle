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

namespace Austral\ApiBundle\Tests\Fixtures;

use Austral\ApiBundle\Security\ApiTokenIssuer;
use Austral\ApiBundle\Security\IssuedApiToken;
use Austral\ApiBundle\Tests\Fixtures\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\ErrorHandler\ErrorHandler;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Austral Api Test Case.
 *
 * A test of the application of the tests (ApiKernel): the schema created, the articles "Austral" (published) and
 * "Storybook" (draft) saved.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
abstract class ApiTestCase extends WebTestCase
{
  /**
   * @var KernelBrowser
   */
  protected KernelBrowser $client;

  /**
   * createKernel
   *
   * @param array<string, mixed> $options
   *
   * @return KernelInterface
   */
  protected static function createKernel(array $options = []): KernelInterface
  {
    return new ApiKernel('test', false, static::apiConfig(), static::withAdmin(), static::withMessenger(), static::withMaintenance());
  }

  /**
   * apiConfig
   * Configuration "austral_api" of the test.
   *
   * @return array<string, mixed>
   */
  public static function apiConfig(): array
  {
    return ['access' => 'public', 'cors' => ['origins' => ['https://www.austral.test']], 'cache' => ['max_age' => 60, 'shared_max_age' => 600]];
  }

  /**
   * withAdmin
   *
   * @return bool
   */
  public static function withAdmin(): bool
  {
    return false;
  }

  /**
   * withMessenger
   *
   * @return bool
   */
  public static function withMessenger(): bool
  {
    return false;
  }

  /**
   * withMaintenance
   *
   * @return bool
   */
  public static function withMaintenance(): bool
  {
    return false;
  }

  /**
   * setUp
   *
   * @return void
   */
  protected function setUp(): void
  {
    $this->client = static::createClient();
    $this->client->disableReboot();
    $doctrine = $this->doctrine();
    new SchemaTool($doctrine)->createSchema($doctrine->getMetadataFactory()->getAllMetadata());
    $doctrine->persist(new Article('1', 'Austral'));
    $doctrine->persist(new Article('2', 'Storybook', false));
    $doctrine->flush();
  }

  /**
   * tearDown
   * FrameworkBundle::boot() registers the ErrorHandler of Symfony as exception handler: it is removed after the test,
   * PHPUnit fails a test that leaves a handler (risky).
   *
   * @return void
   */
  protected function tearDown(): void
  {
    parent::tearDown();
    while (true)
    {
      $handler = set_exception_handler(static fn (\Throwable $exception) => null);
      restore_exception_handler();
      if (!\is_array($handler) || !$handler[0] instanceof ErrorHandler)
      {
        return;
      }
      restore_exception_handler();
    }
  }

  /**
   * service
   *
   * @template T of object
   *
   * @param class-string<T> $id
   *
   * @return T
   */
  protected function service(string $id): object
  {
    $service = static::getContainer()->get($id);
    self::assertInstanceOf($id, $service);

    return $service;
  }

  /**
   * doctrine
   *
   * @return EntityManagerInterface
   */
  protected function doctrine(): EntityManagerInterface
  {
    return $this->service(EntityManagerInterface::class);
  }

  /**
   * clock
   * The clock of the application (FrozenClock).
   *
   * @return FrozenClock
   */
  protected function clock(): FrozenClock
  {
    $clock = static::getContainer()->get('clock');
    self::assertInstanceOf(FrozenClock::class, $clock);

    return $clock;
  }

  /**
   * token
   * A token of the tests, with the right of preview by default.
   *
   * @param string $name
   * @param int    $days
   * @param bool   $preview
   *
   * @return IssuedApiToken
   */
  protected function token(string $name = 'Preview of Austral', int $days = 30, bool $preview = true): IssuedApiToken
  {
    return $this->service(ApiTokenIssuer::class)->issue($name, $days, $preview);
  }

  /**
   * json
   * The JSON of the last response.
   *
   * @return array<array-key, mixed>
   */
  protected function json(): array
  {
    $json = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
    self::assertIsArray($json);

    return $json;
  }
}
