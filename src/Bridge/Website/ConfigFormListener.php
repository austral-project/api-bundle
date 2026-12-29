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

namespace Austral\ApiBundle\Bridge\Website;

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\FormBundle\Field\SwitchField;
use Austral\WebsiteBundle\Entity\Interfaces\ConfigInterface;

/**
 * Austral Config Form Listener.
 *
 * The field "Visible in the API" of the form of a variable of the website (ConfigInterface::getIsExposed()): the resource
 * "config" gives only the variables that have it, whatever the access of the API.
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class ConfigFormListener
{
  /**
   * Fieldset of the form of a variable.
   */
  public const string FIELDSET = 'generalInformation';

  /**
   * Field of the visibility.
   */
  public const string FIELD = 'isExposed';

  /**
   * formConfigure
   * Listener of austral.admin.form.configure.
   *
   * @param FormAdminEvent $event
   *
   * @return void
   */
  public function formConfigure(FormAdminEvent $event): void
  {
    if (!$event->getObject() instanceof ConfigInterface)
    {
      return;
    }
    $event->getMapper()->addFieldset(self::FIELDSET, 'fieldset.generalInformation')
      ->add(SwitchField::create(self::FIELD, ['helper' => 'fields.isExposed.information']));
  }
}
