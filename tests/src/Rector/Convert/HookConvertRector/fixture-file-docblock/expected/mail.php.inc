<?php

namespace Drupal\filedocblock\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for filedocblock.
 */
class MailHooks
{
    /**
     * Implements hook_mail_alter().
     */
    #[Hook('mail_alter')]
    public function mailAlter(array &$message)
    {
        $message['headers']['X-Filedocblock'] = 'set';
    }
}
