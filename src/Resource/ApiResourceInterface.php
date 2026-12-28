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

namespace Austral\ApiBundle\Resource;

use Austral\ApiBundle\Context\ApiContext;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Austral Api Resource Interface.
 *
 * A resource of the API: GET <path>/v1/<name> (its collection) and GET <path>/v1/<name>/{id} (one element). A service
 * tagged "austral_api.resource" (automatic for the classes of the application that implement it). The data are given
 * as they are encoded in JSON, under "data"; null is a 404. A resource without collection or without element gives
 * null for its schema (getCollectionSchema(), getItemSchema()): its route answers 404 and the OpenAPI description
 * does not have it. The resource shows the content not published yet only in preview (ApiContext::isPreview()).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
interface ApiResourceInterface
{
  /**
   * Pattern of the name of a resource (segment of the URL).
   */
  public const string NAME_PATTERN = '/^[a-z0-9][a-z0-9_-]*$/D';

  /**
   * getName
   * Segment of the URL (NAME_PATTERN), unique.
   *
   * @return string
   */
  public function getName(): string;

  /**
   * getDescription
   * What the resource gives, for the OpenAPI description.
   *
   * @return string
   */
  public function getDescription(): string;

  /**
   * getItemSchema
   * The OpenAPI schema of an element (GET <name>/{id}), null without element.
   *
   * @return array<string, mixed>|null
   */
  public function getItemSchema(): ?array;

  /**
   * getCollectionSchema
   * The OpenAPI schema of the collection (GET <name>), null without collection.
   *
   * @return array<string, mixed>|null
   */
  public function getCollectionSchema(): ?array;

  /**
   * getCollectionParameters
   * The OpenAPI parameters of the collection (in: query), besides the common parameters language and domain.
   *
   * @return list<array<string, mixed>>
   */
  public function getCollectionParameters(): array;

  /**
   * collection
   *
   * @param ApiContext $context
   *
   * @return mixed The data of the collection, null for a 404
   *
   * @throws HttpExceptionInterface
   */
  public function collection(ApiContext $context): mixed;

  /**
   * item
   *
   * @param ApiContext $context
   * @param string     $id
   *
   * @return mixed The data of the element, null for a 404
   *
   * @throws HttpExceptionInterface
   */
  public function item(ApiContext $context, string $id): mixed;
}
