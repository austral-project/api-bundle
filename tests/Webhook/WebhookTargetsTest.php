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

namespace Austral\ApiBundle\Tests\Webhook;

use Austral\ApiBundle\Webhook\WebhookTarget;
use Austral\ApiBundle\Webhook\WebhookTargetProviderInterface;
use Austral\ApiBundle\Webhook\WebhookTargets;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The targets of the webhooks: those of the providers, each URL once; the URL of the configuration when they give
 * none; the key never dumped.
 */
#[CoversClass(WebhookTargets::class)]
#[CoversClass(WebhookTarget::class)]
final class WebhookTargetsTest extends TestCase
{
  public function testTheProvidersFirst(): void
  {
    $provider = $this->createMock(WebhookTargetProviderInterface::class);
    $provider->method('getTargets')->willReturnCallback(static fn (?string $domainId): array => 'docs' === $domainId ? [
      new WebhookTarget('https://www.austral-docs.test/api/revalidate', 'docs-secret'),
      new WebhookTarget('https://www.austral-docs.test/api/revalidate', 'other'),
    ] : []);
    $targets = new WebhookTargets([$provider], ' https://www.austral.test/api/revalidate ', 'secret');

    self::assertEquals([new WebhookTarget('https://www.austral-docs.test/api/revalidate', 'docs-secret')], $targets->forDomain('docs'));
    self::assertEquals([new WebhookTarget('https://www.austral.test/api/revalidate', 'secret')], $targets->forDomain('austral'), 'The configuration.');
    self::assertNotNull($targets->find('docs', 'https://www.austral-docs.test/api/revalidate'));
    self::assertNull($targets->find('docs', 'https://www.austral.test/api/revalidate'));
    self::assertSame([], new WebhookTargets([], null, null)->forDomain(null));
  }

  public function testTheKeyIsNotDumped(): void
  {
    $target = new WebhookTarget('https://www.austral.test/api/revalidate', 'secret');

    self::assertSame(['url' => 'https://www.austral.test/api/revalidate', 'secret' => '*****'], $target->__debugInfo());
    self::assertStringNotContainsString('secret\'', print_r($target, true));
  }
}
