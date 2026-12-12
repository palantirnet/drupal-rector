<?php

namespace Drupal\hookconvertrector_set\Hook;

use Drupal\Core\Site\Settings;
use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for hookconvertrector_set.
 */
class MailHooks
{
    /**
     * Implements hook_mail_alter().
     */
    #[Hook('mail_alter')]
    public function mailAlter(array &$message)
    {
        $message['headers']['X-Hookconvertrector'] = \Drupal\Core\Site\Settings::get('hookconvertrector_set_header', 'set');
    }
}
