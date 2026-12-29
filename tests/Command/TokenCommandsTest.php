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

namespace Austral\ApiBundle\Tests\Command;

use Austral\ApiBundle\Command\TokenCreateCommand;
use Austral\ApiBundle\Command\TokenListCommand;
use Austral\ApiBundle\Command\TokenRevokeCommand;
use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\ApiBundle\Security\ApiTokenGenerator;
use Austral\ApiBundle\Security\ApiTokenIssuer;
use Austral\ApiBundle\Tests\Fixtures\ApiTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The commands of the preview tokens: creation (shown once, only its hash stored), list (never the token nor its
 * hash), revocation.
 */
#[CoversClass(TokenCreateCommand::class)]
#[CoversClass(TokenListCommand::class)]
#[CoversClass(TokenRevokeCommand::class)]
#[CoversClass(ApiTokenIssuer::class)]
#[CoversClass(ApiTokenGenerator::class)]
final class TokenCommandsTest extends ApiTestCase
{
  public function testCreateListRevoke(): void
  {
    $create = $this->command('austral:api:token:create');
    self::assertSame(Command::SUCCESS, $create->execute(['name' => 'Preview of Storybook', '--days' => '30']));
    preg_match('/austral_api_[0-9a-f]{64}/', $create->getDisplay(), $matches);
    self::assertNotEmpty($matches, 'The token is shown.');
    $token = $matches[0] ?? '';
    $entity = $this->doctrine()->getRepository(ApiTokenInterface::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
    self::assertInstanceOf(ApiTokenInterface::class, $entity);
    self::assertSame('Preview of Storybook', $entity->getName());
    self::assertFalse($entity->isPreview(), 'The published content only, without --preview.');
    self::assertSame(substr($token, 0, 16), $entity->getTokenPrefix());
    self::assertEquals(new \DateTimeImmutable('2026-07-01T10:00:00+00:00'), $entity->getExpiresAt());

    $list = $this->command('austral:api:token:list');
    self::assertSame(Command::SUCCESS, $list->execute([]));
    self::assertStringContainsString('Preview of Storybook', $list->getDisplay());
    self::assertStringContainsString('active', $list->getDisplay());
    self::assertStringNotContainsString($token, $list->getDisplay());
    self::assertStringNotContainsString($entity->getTokenHash(), $list->getDisplay());

    $revoke = $this->command('austral:api:token:revoke');
    self::assertSame(Command::SUCCESS, $revoke->execute(['id' => $entity->getId()]));
    self::assertStringContainsString('revoked', $revoke->getDisplay());
    self::assertSame(Command::SUCCESS, $revoke->execute(['id' => $entity->getId()]));
    self::assertStringContainsString('already revoked', $revoke->getDisplay());
    self::assertSame(Command::FAILURE, $revoke->execute(['id' => 'unknown']));
  }

  public function testTheValuesAreChecked(): void
  {
    $create = $this->command('austral:api:token:create');

    self::assertSame(Command::INVALID, $create->execute(['name' => 'Demo', '--days' => '0']));
    self::assertSame(Command::INVALID, $create->execute(['name' => 'Demo', '--days' => '366']));
    self::assertSame(Command::INVALID, $create->execute(['name' => ' ']));
    self::assertSame(Command::INVALID, $create->execute(['name' => str_repeat('a', 101)]));
    self::assertSame([], $this->doctrine()->getRepository(ApiTokenInterface::class)->findAll());
  }

  public function testNoToken(): void
  {
    $list = $this->command('austral:api:token:list');

    self::assertSame(Command::SUCCESS, $list->execute([]));
    self::assertStringContainsString('No API token.', $list->getDisplay());
  }

  /**
   * command
   *
   * @param string $name
   *
   * @return CommandTester
   */
  private function command(string $name): CommandTester
  {
    $kernel = self::$kernel;
    self::assertNotNull($kernel);

    return new CommandTester(new Application($kernel)->find($name));
  }
}
