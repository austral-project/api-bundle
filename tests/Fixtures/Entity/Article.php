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

namespace Austral\ApiBundle\Tests\Fixtures\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Austral Article of the tests.
 *
 * A content of the test application: a resource of the API (ArticleResource) and a subject of the webhooks
 * (ArticleWebhookSubject).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
#[ORM\Table(name: 'test_article')]
#[ORM\Entity]
class Article
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  private string $id;

  /**
   * @var string
   */
  #[ORM\Column(name: 'title', type: Types::STRING, length: 255)]
  private string $title;

  /**
   * @var bool
   */
  #[ORM\Column(name: 'published', type: Types::BOOLEAN)]
  private bool $published;

  /**
   * Article constructor
   *
   * @param string $id
   * @param string $title
   * @param bool   $published
   */
  public function __construct(string $id, string $title, bool $published = true)
  {
    $this->id = $id;
    $this->title = $title;
    $this->published = $published;
  }

  /**
   * getId
   *
   * @return string
   */
  public function getId(): string
  {
    return $this->id;
  }

  /**
   * getTitle
   *
   * @return string
   */
  public function getTitle(): string
  {
    return $this->title;
  }

  /**
   * setTitle
   *
   * @param string $title
   *
   * @return $this
   */
  public function setTitle(string $title): self
  {
    $this->title = $title;

    return $this;
  }

  /**
   * isPublished
   *
   * @return bool
   */
  public function isPublished(): bool
  {
    return $this->published;
  }
}
