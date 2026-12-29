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

namespace Austral\ApiBundle\Bridge\Admin\Listener;

use Austral\ApiBundle\Bridge\Admin\ApiTokenAdmin;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Austral No Store Listener.
 *
 * The response of a request marked by ApiTokenAdmin (a token just created, shown once) or by ApiExplorerAdmin (the
 * answer of a try, that can hold drafts) is private and not stored: neither the browser nor a proxy keeps it.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class NoStoreListener
{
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
    if ($event->isMainRequest() && true === $event->getRequest()->attributes->get(ApiTokenAdmin::ATTRIBUTE_NO_STORE))
    {
      $event->getResponse()->headers->set('Cache-Control', 'no-store, private');
      $event->getResponse()->headers->set('Pragma', 'no-cache');
    }
  }
}
