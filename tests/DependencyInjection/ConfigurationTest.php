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

namespace Austral\ApiBundle\Tests\DependencyInjection;

use Austral\ApiBundle\DependencyInjection\Configuration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Config\Definition\Processor;

/**
 * The configuration austral_api: its defaults and the values refused.
 */
#[CoversClass(Configuration::class)]
final class ConfigurationTest extends TestCase
{
  public function testTheDefaults(): void
  {
    self::assertSame([
      'path' => '/api',
      'access' => 'token',
      'cors' => ['origins' => []],
      'cache' => ['max_age' => 0, 'shared_max_age' => 300],
      'webhook' => ['url' => null, 'secret' => null, 'timeout' => 5],
      'content_block' => ['channel' => 'api'],
      'entities' => ['token' => 'App\\Entity\\Austral\\ApiBundle\\ApiToken'],
    ], self::process([]));
  }

  public function testAConfiguration(): void
  {
    $config = self::process(['path' => '/headless', 'cors' => ['origins' => ['https://www.austral.test', 'http://localhost:3000']], 'webhook' => ['url' => 'https://www.austral.test/api/revalidate', 'secret' => 'key']]);

    self::assertSame('/headless', $config['path']);
    self::assertSame(['https://www.austral.test', 'http://localhost:3000'], $config['cors']['origins']);
    self::assertSame('https://www.austral.test/api/revalidate', $config['webhook']['url']);
  }

  /**
   * invalidConfigurations
   *
   * @return iterable<string, array{array<string, mixed>}>
   */
  public static function invalidConfigurations(): iterable
  {
    yield 'path without /' => [['path' => 'api']];
    yield 'path ending with /' => [['path' => '/api/']];
    yield 'origin with a path' => [['cors' => ['origins' => ['https://www.austral.test/']]]];
    yield 'origin without scheme' => [['cors' => ['origins' => ['www.austral.test']]]];
    yield 'negative cache' => [['cache' => ['max_age' => -1]]];
    yield 'channel' => [['content_block' => ['channel' => 'API!']]];
    yield 'access' => [['access' => 'private']];
    yield 'timeout' => [['webhook' => ['timeout' => 0]]];
  }

  /**
   * testAnInvalidConfiguration
   *
   * @param array<string, mixed> $config
   *
   * @return void
   */
  #[DataProvider('invalidConfigurations')]
  public function testAnInvalidConfiguration(array $config): void
  {
    $this->expectException(InvalidConfigurationException::class);

    self::process($config);
  }

  /**
   * process
   *
   * @param array<string, mixed> $config
   *
   * @return array<string, mixed>
   */
  public static function process(array $config): array
  {
    return new Processor()->processConfiguration(new Configuration(), [$config]);
  }
}
