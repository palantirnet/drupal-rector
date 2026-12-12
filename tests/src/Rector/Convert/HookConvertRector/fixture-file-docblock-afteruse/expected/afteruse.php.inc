<?php

namespace Drupal\afteruse\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for afteruse.
 */
class AfteruseHooks
{
    /**
     * Implements hook_mail_alter().
     */
    #[Hook('mail_alter')]
    public function mailAlter(array &$message)
    {
        $message['headers']['X-Afteruse'] = 'set';
    }
}
