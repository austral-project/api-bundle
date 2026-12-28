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
 * Austral Webhook Exception.
 *
 * A call of a webhook that failed: no answer, or an answer that is not a success. Its message never has the key of the
 * signature.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class WebhookException extends \RuntimeException
{
}
