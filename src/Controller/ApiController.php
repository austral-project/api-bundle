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

namespace Austral\ApiBundle\Controller;

use Austral\ApiBundle\Context\ApiContextFactory;
use Austral\ApiBundle\Http\ApiPath;
use Austral\ApiBundle\Http\ApiResponder;
use Austral\ApiBundle\OpenApi\OpenApiBuilder;
use Austral\ApiBundle\Resource\ApiResourceInterface;
use Austral\ApiBundle\Resource\ApiResourceRegistry;
use Austral\ApiBundle\Security\ApiTokenResolver;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Austral Api Controller.
 *
 * The routes of the API (config/routes.yaml, under <path>/v1):
 * - openapi: the OpenAPI description (OpenApiBuilder), with the same access as the data (ApiTokenResolver);
 * - collection and item: a resource (ApiResourceRegistry), in its context (ApiContextFactory: the token, the
 *   language, the domain), its data under "data" (ApiResponder); an unknown resource, a resource without collection
 *   or without element, and a resource that gives null answer 404;
 * - options: the preflight of CORS, 204 (the headers of CORS are added by ApiHttpListener).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiController
{
  /**
   * ApiController constructor
   *
   * @param ApiResourceRegistry $resources
   * @param ApiContextFactory   $contextFactory
   * @param ApiResponder        $responder
   * @param OpenApiBuilder      $openApiBuilder
   * @param ApiPath             $path
   * @param ApiTokenResolver    $tokenResolver
   */
  public function __construct(
    private ApiResourceRegistry $resources,
    private ApiContextFactory $contextFactory,
    private ApiResponder $responder,
    private OpenApiBuilder $openApiBuilder,
    private ApiPath $path,
    private ApiTokenResolver $tokenResolver,
  ) {
  }

  /**
   * openapi
   *
   * @param Request $request
   *
   * @return Response
   *
   * @throws HttpExceptionInterface when the token is missing or not valid (401)
   * @throws \JsonException         when the description cannot be encoded
   */
  public function openapi(Request $request): Response
  {
    $token = $this->tokenResolver->resolve($request);

    return $this->responder->json($request, $this->openApiBuilder->build($request->getBasePath().$this->path->getVersionPath()), null !== $token);
  }

  /**
   * collection
   *
   * @param Request $request
   * @param string  $resource Name of the resource
   *
   * @return Response
   *
   * @throws HttpExceptionInterface for an unknown resource or data (404), an invalid token (401)
   * @throws \JsonException         when the data cannot be encoded
   */
  public function collection(Request $request, string $resource): Response
  {
    // The access first: without a token, an unknown resource is not told apart from another one
    $context = $this->contextFactory->create($request);
    $apiResource = $this->resource($resource, false);

    return $this->responder->data($request, $apiResource->collection($context) ?? throw new NotFoundHttpException('No data.'), null !== $context->getToken(), $context->isPreview());
  }

  /**
   * item
   *
   * @param Request $request
   * @param string  $resource Name of the resource
   * @param string  $id
   *
   * @return Response
   *
   * @throws HttpExceptionInterface for an unknown resource or element (404), an invalid token (401)
   * @throws \JsonException         when the data cannot be encoded
   */
  public function item(Request $request, string $resource, string $id): Response
  {
    $context = $this->contextFactory->create($request);
    $apiResource = $this->resource($resource, true);

    return $this->responder->data($request, $apiResource->item($context, $id) ?? throw new NotFoundHttpException('No data.'), null !== $context->getToken(), $context->isPreview());
  }

  /**
   * options
   * The preflight of CORS.
   *
   * @return Response
   */
  public function options(): Response
  {
    return new Response('', Response::HTTP_NO_CONTENT);
  }

  /**
   * resource
   *
   * @param string $name
   * @param bool   $item True for an element, false for the collection
   *
   * @return ApiResourceInterface
   *
   * @throws NotFoundHttpException when the resource is unknown or has no element or no collection
   */
  private function resource(string $name, bool $item): ApiResourceInterface
  {
    $resource = $this->resources->get($name);
    if (null === $resource || null === ($item ? $resource->getItemSchema() : $resource->getCollectionSchema()))
    {
      throw new NotFoundHttpException(\sprintf('No API resource "%s".', $name));
    }

    return $resource;
  }
}
