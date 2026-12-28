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

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Austral Webhook Sender.
 *
 * Calls a webhook: POST of the event in JSON, with the headers X-Austral-Event (the event) and X-Austral-Signature
 * ("sha256=" and the HMAC SHA-256 of the body with the key of the target, when it has one), through
 * symfony/http-client. A call without answer or whose answer is not a success (2xx) fails (WebhookException), the
 * key never in its message.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class WebhookSender
{
  /**
   * Header of the event.
   */
  public const string HEADER_EVENT = 'X-Austral-Event';

  /**
   * Header of the signature.
   */
  public const string HEADER_SIGNATURE = 'X-Austral-Signature';

  /**
   * WebhookSender constructor
   *
   * @param HttpClientInterface|null $httpClient null without symfony/http-client: every call fails
   * @param int                      $timeout    Seconds of a call (austral_api.webhook.timeout)
   */
  public function __construct(
    private ?HttpClientInterface $httpClient = null,
    private int $timeout = 5,
  ) {
  }

  /**
   * signature
   * The value of the header X-Austral-Signature of a body: "sha256=" and its HMAC SHA-256 with the key.
   *
   * @param string $body
   * @param string $secret
   *
   * @return string
   */
  public static function signature(string $body, #[\SensitiveParameter] string $secret): string
  {
    return 'sha256='.hash_hmac('sha256', $body, $secret);
  }

  /**
   * send
   *
   * @param WebhookTarget        $target
   * @param array<string, mixed> $payload The event (event, type, id, urls, domain, date)
   *
   * @return void
   *
   * @throws WebhookException when the call fails
   * @throws \JsonException   when the event cannot be encoded
   */
  public function send(WebhookTarget $target, array $payload): void
  {
    if (null === $this->httpClient)
    {
      throw new WebhookException('The webhooks need symfony/http-client.');
    }
    $body = json_encode($payload, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    $headers = [
      'Content-Type' => 'application/json',
      self::HEADER_EVENT => \is_string($payload['event'] ?? null) ? $payload['event'] : '',
    ];
    if ('' !== $target->secret)
    {
      $headers[self::HEADER_SIGNATURE] = self::signature($body, $target->secret);
    }
    try
    {
      $status = $this->httpClient->request('POST', $target->url, [
        'headers' => $headers,
        'body' => $body,
        'timeout' => $this->timeout,
        'max_redirects' => 0,
      ])->getStatusCode();
    }
    catch (HttpClientException $exception)
    {
      throw new WebhookException(\sprintf('The webhook %s did not answer: %s', $target->url, $exception->getMessage()), 0, $exception);
    }
    if ($status < 200 || $status >= 300)
    {
      throw new WebhookException(\sprintf('The webhook %s answered %d.', $target->url, $status));
    }
  }
}
