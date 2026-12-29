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

namespace Austral\ApiBundle\Entity;

use Austral\ApiBundle\Entity\Interfaces\ApiTokenInterface;
use Austral\EntityBundle\Entity\Entity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Austral Api Token.
 *
 * Mapped superclass of the token of the application (App\Entity\Austral\ApiBundle\ApiToken), linked to
 * no user.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 *
 * @extends Entity<object>
 */
#[ORM\MappedSuperclass]
abstract class ApiToken extends Entity implements ApiTokenInterface
{
  /**
   * @var string
   */
  #[ORM\Column(name: 'id', type: Types::STRING, length: 40)]
  #[ORM\Id]
  protected string $id;

  /**
   * @var string
   */
  #[ORM\Column(name: 'name', type: Types::STRING, length: 100)]
  protected string $name = '';

  /**
   * @var string
   */
  #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64, unique: true)]
  protected string $tokenHash = '';

  /**
   * @var string
   */
  #[ORM\Column(name: 'token_prefix', type: Types::STRING, length: 16)]
  protected string $tokenPrefix = '';

  /**
   * @var bool
   */
  #[ORM\Column(name: 'preview', type: Types::BOOLEAN, options: ['default' => false])]
  protected bool $preview = false;

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $createdAt;

  /**
   * @var \DateTimeImmutable
   */
  #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
  protected \DateTimeImmutable $expiresAt;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $lastUsedAt = null;

  /**
   * @var \DateTimeImmutable|null
   */
  #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
  protected ?\DateTimeImmutable $revokedAt = null;

  /**
   * ApiToken constructor
   */
  public function __construct()
  {
    parent::__construct();
    $this->id = Uuid::v7()->toRfc4122();
    $this->createdAt = new \DateTimeImmutable();
    $this->expiresAt = $this->createdAt;
  }

  /**
   * {@inheritDoc}
   */
  public function __toString(): string
  {
    return "{$this->name} ({$this->tokenPrefix}…)";
  }

  /**
   * arrayObject
   * Never the hash of the token.
   *
   * @return array<string, mixed>
   */
  public function arrayObject(): array
  {
    return [
      'id' => $this->getId(),
      'name' => $this->name,
      'prefix' => $this->tokenPrefix,
      'preview' => $this->preview,
      'createdAt' => $this->createdAt->format(\DATE_ATOM),
      'expiresAt' => $this->expiresAt->format(\DATE_ATOM),
      'lastUsedAt' => $this->lastUsedAt?->format(\DATE_ATOM),
      'revokedAt' => $this->revokedAt?->format(\DATE_ATOM),
    ];
  }

  /**
   * {@inheritDoc}
   */
  public function getName(): string
  {
    return $this->name;
  }

  /**
   * {@inheritDoc}
   */
  public function setName(string $name): self
  {
    $this->name = $name;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTokenHash(): string
  {
    return $this->tokenHash;
  }

  /**
   * {@inheritDoc}
   */
  public function setTokenHash(string $tokenHash): self
  {
    $this->tokenHash = $tokenHash;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getTokenPrefix(): string
  {
    return $this->tokenPrefix;
  }

  /**
   * {@inheritDoc}
   */
  public function setTokenPrefix(string $tokenPrefix): self
  {
    $this->tokenPrefix = $tokenPrefix;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isPreview(): bool
  {
    return $this->preview;
  }

  /**
   * {@inheritDoc}
   */
  public function setPreview(bool $preview): self
  {
    $this->preview = $preview;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getCreatedAt(): \DateTimeImmutable
  {
    return $this->createdAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setCreatedAt(\DateTimeImmutable $createdAt): self
  {
    $this->createdAt = $createdAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getExpiresAt(): \DateTimeImmutable
  {
    return $this->expiresAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setExpiresAt(\DateTimeImmutable $expiresAt): self
  {
    $this->expiresAt = $expiresAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getLastUsedAt(): ?\DateTimeImmutable
  {
    return $this->lastUsedAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setLastUsedAt(?\DateTimeImmutable $lastUsedAt): self
  {
    $this->lastUsedAt = $lastUsedAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function getRevokedAt(): ?\DateTimeImmutable
  {
    return $this->revokedAt;
  }

  /**
   * {@inheritDoc}
   */
  public function setRevokedAt(?\DateTimeImmutable $revokedAt): self
  {
    $this->revokedAt = $revokedAt;

    return $this;
  }

  /**
   * {@inheritDoc}
   */
  public function isValid(\DateTimeImmutable $now): bool
  {
    return null === $this->revokedAt && $this->expiresAt > $now;
  }
}
