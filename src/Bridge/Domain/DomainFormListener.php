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

namespace Austral\ApiBundle\Bridge\Domain;

use Austral\AdminBundle\Event\FormAdminEvent;
use Austral\DomainBundle\Entity\Interfaces\DomainInterface;
use Austral\FormBundle\Field\TextField;
use Austral\FormBundle\Layout\Group;
use Random\RandomException;
use Symfony\Component\Validator\Constraints\Url;

/**
 * Austral Domain Form Listener.
 *
 * The group "API" of the form of a domain (domain-bundle), in its configuration: the URL of the webhook called when a
 * content of the site changes, and the key of the signature of its calls (empty: a new key is generated when the
 * domain is saved). Saved in the configuration of the domain (DomainWebhookTargetProvider::KEY_URL, KEY_SECRET); not
 * for a domain of a language, which uses the webhook of its master domain (the fields are hidden as those of the
 * maintenance, and never saved for it).
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
final class DomainFormListener
{
  /**
   * Fieldset of the configuration of the form of a domain.
   */
  public const string FIELDSET = 'domainConfig';

  /**
   * Group of the fields.
   */
  public const string GROUP = 'api';

  /**
   * Field of the URL of the webhook.
   */
  public const string FIELD_URL = 'apiWebhookUrl';

  /**
   * Field of the key of the signature.
   */
  public const string FIELD_SECRET = 'apiWebhookSecret';

  /**
   * Bytes of a generated key.
   */
  public const int SECRET_BYTES = 32;

  /**
   * Attributes of the rows of the fields: hidden for a domain of a language (script of the form of the domains).
   *
   * @var array<string, string>
   */
  public const array ROW_ATTR = ['class' => 'view-element-by-choices-language domain-not-language'];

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
    if (!$event->getObject() instanceof DomainInterface)
    {
      return;
    }
    $event->getMapper()->addFieldset(self::FIELDSET, 'fieldset.domainConfig')
      ->addGroup(self::GROUP, 'groups.api')
        ->setStyle(Group::STYLE_CARD)
        ->add(TextField::create(self::FIELD_URL, [
          'helper' => 'fields.apiWebhookUrl.information',
          'row_attr' => self::ROW_ATTR,
          'constraints' => [new Url(protocols: ['http', 'https'], requireTld: false)],
          'getter' => static fn (DomainInterface $domain): ?string => \is_string($value = $domain->getConfigKey(DomainWebhookTargetProvider::KEY_URL)) ? $value : null,
          'setter' => static function (DomainInterface $domain, mixed $value): void {
            if (!$domain->getIsTranslate())
            {
              $domain->setConfigKey(DomainWebhookTargetProvider::KEY_URL, \is_string($value) && '' !== trim($value) ? trim($value) : null);
            }
          },
        ]))
        ->add(TextField::create(self::FIELD_SECRET, [
          'helper' => 'fields.apiWebhookSecret.information',
          'row_attr' => self::ROW_ATTR,
          'getter' => static fn (DomainInterface $domain): ?string => \is_string($value = $domain->getConfigKey(DomainWebhookTargetProvider::KEY_SECRET)) ? $value : null,
          'setter' => static function (DomainInterface $domain, mixed $value): void {
            if (!$domain->getIsTranslate())
            {
              $domain->setConfigKey(DomainWebhookTargetProvider::KEY_SECRET, \is_string($value) && '' !== trim($value) ? trim($value) : self::generateSecret());
            }
          },
        ]))
      ->end();
  }

  /**
   * generateSecret
   *
   * @return string A new key of signature, hexadecimal
   *
   * @throws RandomException when no source of randomness is available
   */
  public static function generateSecret(): string
  {
    return bin2hex(random_bytes(self::SECRET_BYTES));
  }
}
