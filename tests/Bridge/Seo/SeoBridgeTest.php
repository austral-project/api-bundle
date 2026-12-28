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

namespace Austral\ApiBundle\Tests\Bridge\Seo;

use Austral\ApiBundle\Bridge\Seo\RedirectionNormalizer;
use Austral\ApiBundle\Bridge\Seo\RedirectionsResource;
use Austral\ApiBundle\Bridge\Seo\SeoNormalizerExtension;
use Austral\ApiBundle\Context\ApiContext;
use Austral\Contracts\Entity\EntityInterface;
use Austral\SeoBundle\Configuration\SeoConfiguration;
use Austral\SeoBundle\Context\UrlContext;
use Austral\SeoBundle\Context\UrlContextProviderInterface;
use Austral\SeoBundle\Entity\Interfaces\RedirectionInterface;
use Austral\SeoBundle\Entity\Interfaces\UrlParameterInterface;
use Austral\SeoBundle\EntityManager\RedirectionEntityManager;
use Austral\SeoBundle\EntityManager\UrlParameterEntityManager;
use Austral\SeoBundle\Mapping\UrlObjectRegistry;
use Austral\SeoBundle\Repository\RedirectionRepository;
use Austral\SeoBundle\Repository\UrlParameterRepository;
use Austral\SeoBundle\Seo\SeoMetadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * The bridge with seo-bundle: the redirections given to the front-end (the rules of the website), the resource
 * "redirections" and the SEO of an object with a URL.
 */
#[CoversClass(RedirectionNormalizer::class)]
#[CoversClass(RedirectionsResource::class)]
#[CoversClass(SeoNormalizerExtension::class)]
final class SeoBridgeTest extends TestCase
{
  public function testTheRedirections(): void
  {
    $normalizer = $this->normalizer();

    self::assertSame(['source' => '/old', 'url' => '/new', 'status' => 301], $normalizer->normalize($this->redirection('old', 'new')));
    self::assertSame(['source' => '/docs', 'url' => 'https://www.austral-docs.test/', 'status' => 302], $normalizer->normalize($this->redirection('docs', 'https://www.austral-docs.test/', 302)));
    self::assertSame(['source' => '/gone', 'url' => null, 'status' => 410], $normalizer->normalize($this->redirection('gone', null, 410)));
    self::assertNull($normalizer->normalize($this->redirection('away', 'https://en.austral-docs.test/')), 'A host that is not allowed.');
    self::assertNull($normalizer->normalize($this->redirection('empty', null)), 'No destination.');
    self::assertNull($normalizer->normalize($this->redirection('script', 'javascript:alert(1)')), 'Not an URL of a host.');
  }

  public function testTheResourceOfTheRedirections(): void
  {
    $repository = $this->createMock(RedirectionRepository::class);
    $repository->expects(self::once())->method('findBy')
      ->with(['isActive' => true, 'domainId' => 'docs', 'language' => 'en'], ['urlSource' => 'ASC'])
      ->willReturn([$this->redirection('old', 'new'), $this->redirection('away', 'https://en.austral-docs.test/')]);
    $redirections = $this->createMock(RedirectionEntityManager::class);
    $redirections->method('getRepository')->willReturn($repository);
    $resource = new RedirectionsResource($redirections, $this->contexts(new UrlContext('docs', 'en')), $this->normalizer());
    $context = new ApiContext(Request::create('/api/v1/redirections'));

    self::assertSame([['source' => '/old', 'url' => '/new', 'status' => 301]], $resource->collection($context));
    self::assertNull($resource->item($context, 'old'));
    self::assertNull($resource->getItemSchema());
  }

  public function testTheSeoOfAnObject(): void
  {
    $object = $this->createMock(EntityInterface::class);
    $object->method('getId')->willReturn('12');
    $urlParameter = $this->createMock(UrlParameterInterface::class);
    $repository = $this->createMock(UrlParameterRepository::class);
    $repository->method('retrieveByObject')->willReturnCallback(static fn (string $class, string $id): ?UrlParameterInterface => '12' === $id ? $urlParameter : null);
    $urlParameters = $this->createMock(UrlParameterEntityManager::class);
    $urlParameters->method('getRepository')->willReturn($repository);
    $registry = $this->createMock(UrlObjectRegistry::class);
    $registry->method('isMapped')->willReturnCallback(static fn (object|string $object): bool => $object instanceof EntityInterface);
    $registry->method('getObjectClass')->willReturn('App\\Entity\\Page');
    $metadata = $this->createMock(SeoMetadata::class);
    $metadata->method('getTitle')->willReturn('Austral - Demo');
    $metadata->method('getDescription')->willReturn('The demo of Austral.');
    $metadata->method('getCanonical')->willReturn('https://www.austral.test/demo');
    $metadata->method('getRobots')->willReturn('index, follow');
    $metadata->method('getAlternates')->willReturn([['hreflang' => 'x-default', 'url' => 'https://www.austral.test/demo']]);
    $metadata->method('getJsonLd')->willReturn('{"@context":"https://schema.org"}');
    $given = [];
    $metadata->method('setUrlParameter')->willReturnCallback(static function (?UrlParameterInterface $url) use (&$given, $metadata): SeoMetadata {
      $given[] = $url;

      return $metadata;
    });
    $extension = new SeoNormalizerExtension($metadata, $urlParameters, $registry, $this->contexts(new UrlContext(null, 'fr')));
    $context = new ApiContext(Request::create('/api/v1/pages/12'));

    self::assertTrue($extension->supports($object, $context));
    self::assertFalse($extension->supports(new \stdClass(), $context));
    $data = $extension->extend($object, ['id' => '12'], $context);

    self::assertSame('Austral - Demo', $data['seo']['title'] ?? null);
    self::assertSame('index, follow', $data['seo']['robots'] ?? null);
    self::assertSame(['@context' => 'https://schema.org'], $data['seo']['jsonLd'] ?? null);
    self::assertSame([$urlParameter, null], $given, 'The URL of the object, then none: the page of the request is not changed.');
  }

  /**
   * normalizer
   *
   * @return RedirectionNormalizer
   */
  private function normalizer(): RedirectionNormalizer
  {
    $configuration = $this->createMock(SeoConfiguration::class);
    $configuration->method('get')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => 'redirection.allowed_domains' === $key ? ['WWW.AUSTRAL-DOCS.TEST'] : $default);

    return new RedirectionNormalizer($configuration);
  }

  /**
   * redirection
   *
   * @param string      $source
   * @param string|null $destination
   * @param int         $status
   *
   * @return RedirectionInterface<object>
   */
  private function redirection(string $source, ?string $destination, int $status = 301): RedirectionInterface
  {
    $redirection = $this->createMock(RedirectionInterface::class);
    $redirection->method('getUrlSource')->willReturn($source);
    $redirection->method('getUrlDestination')->willReturn($destination);
    $redirection->method('getStatusCode')->willReturn($status);

    return $redirection;
  }

  /**
   * contexts
   *
   * @param UrlContext $current
   *
   * @return UrlContextProviderInterface
   */
  private function contexts(UrlContext $current): UrlContextProviderInterface
  {
    $provider = $this->createMock(UrlContextProviderInterface::class);
    $provider->method('getCurrentContext')->willReturn($current);

    return $provider;
  }
}
