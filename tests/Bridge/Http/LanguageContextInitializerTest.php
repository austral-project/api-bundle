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

namespace Austral\ApiBundle\Tests\Bridge\Http;

use Austral\ApiBundle\Bridge\Http\LanguageContextInitializer;
use Austral\ApiBundle\Context\ApiContext;
use Austral\HttpBundle\Services\HttpRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The bridge with http-bundle: the language asked for is the language of the request of the site, none is set
 * without ?language=.
 */
#[CoversClass(LanguageContextInitializer::class)]
final class LanguageContextInitializerTest extends TestCase
{
  public function testTheLanguageAskedFor(): void
  {
    $httpRequest = $this->createMock(HttpRequest::class);
    $httpRequest->expects(self::once())->method('setLanguage')->with('en')->willReturn($httpRequest);
    $initializer = new LanguageContextInitializer($httpRequest);

    $initializer->initialize(ApiContext::fromRequest(Request::create('/api/v1/pages', 'GET', ['language' => 'en'])));
    $initializer->initialize(ApiContext::fromRequest(Request::create('/api/v1/pages')));
  }
}
