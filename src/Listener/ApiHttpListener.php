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

namespace Austral\ApiBundle\Listener;

use Austral\ApiBundle\Http\ApiPath;
use Austral\ApiBundle\Http\ApiResponder;
use Austral\ApiBundle\Http\CorsPolicy;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Austral Api Http Listener.
 *
 * The main requests under the path of the API (ApiPath), whatever their route:
 * - kernel.request (priority PRIORITY_REQUEST, before the maintenance of http-bundle at 35): the format of the request
 *   is json, the maintenance answers in JSON;
 * - kernel.exception: the error in JSON (ApiResponder::error()), never a trace, the headers of the HTTP exception kept
 *   (WWW-Authenticate, Allow...); the log of the error by the framework is not changed;
 * - kernel.response: the headers of CORS (CorsPolicy), on the data, the errors and the maintenance.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final readonly class ApiHttpListener
{
  /**
   * Priority on kernel.request: before the maintenance of http-bundle (35).
   */
  public const int PRIORITY_REQUEST = 38;

  /**
   * ApiHttpListener constructor
   *
   * @param ApiPath      $path
   * @param ApiResponder $responder
   * @param CorsPolicy   $cors
   */
  public function __construct(
    private ApiPath $path,
    private ApiResponder $responder,
    private CorsPolicy $cors,
  ) {
  }

  /**
   * onRequest
   * Listener of kernel.request.
   *
   * @param RequestEvent $event
   *
   * @return void
   */
  public function onRequest(RequestEvent $event): void
  {
    if ($event->isMainRequest() && $this->path->matches($event->getRequest()))
    {
      $event->getRequest()->setRequestFormat('json');
    }
  }

  /**
   * onException
   * Listener of kernel.exception.
   *
   * @param ExceptionEvent $event
   *
   * @return void
   */
  public function onException(ExceptionEvent $event): void
  {
    if (!$event->isMainRequest() || !$this->path->matches($event->getRequest()))
    {
      return;
    }
    $exception = $event->getThrowable();
    if ($exception instanceof HttpExceptionInterface)
    {
      $headers = array_filter($exception->getHeaders(), static fn (mixed $value): bool => \is_string($value));
      $event->setResponse($this->responder->error($exception->getStatusCode(), $headers));
    }
    else
    {
      $event->setResponse($this->responder->error(500));
    }
    // The status of the response is the one of the error (not changed to 500 by the kernel)
    $event->allowCustomResponseCode();
  }

  /**
   * onResponse
   * Listener of kernel.response.
   *
   * @param ResponseEvent $event
   *
   * @return void
   */
  public function onResponse(ResponseEvent $event): void
  {
    $request = $event->getRequest();
    if ($event->isMainRequest() && $this->path->matches($request))
    {
      $this->cors->apply($request, $event->getResponse(), self::isPreflight($request));
    }
  }

  /**
   * isPreflight
   * A preflight request of CORS: OPTIONS with Access-Control-Request-Method.
   *
   * @param Request $request
   *
   * @return bool
   */
  public static function isPreflight(Request $request): bool
  {
    return $request->isMethod('OPTIONS') && $request->headers->has('Access-Control-Request-Method');
  }
}
