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

namespace Austral\ApiBundle\Webhook;

/**
 * Austral Webhook Target.
 *
 * A URL called by the webhooks, with the key of the signature of its calls. The key is hidden from the dumps.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WebhookTarget
{
  /**
   * WebhookTarget constructor
   *
   * @param string $url
   * @param string $secret Key of the signature (HMAC SHA-256 of the body), "" for calls without signature
   */
  public function __construct(
    public string $url,
    #[\SensitiveParameter] public string $secret = '',
  ) {
  }

  /**
   * __debugInfo
   * The key is not dumped.
   *
   * @return array<string, mixed>
   */
  public function __debugInfo(): array
  {
    return ['url' => $this->url, 'secret' => '' === $this->secret ? '' : '*****'];
  }
}
