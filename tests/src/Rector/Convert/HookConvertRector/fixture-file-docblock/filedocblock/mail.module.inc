<?php

/**
 * @file
 * Mail hooks for the file docblock fixture.
 */

/**
 * Implements hook_mail_alter().
 */
function filedocblock_mail_alter(array &$message)
{
    $message['headers']['X-Filedocblock'] = 'set';
}
?>
-----
<?php

/**
 * @file
 * Mail hooks for the file docblock fixture.
 */

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\filedocblock\Hook\MailHooks;

/**
 * Implements hook_mail_alter().
 */
#[LegacyHook]
function filedocblock_mail_alter(array &$message)
{
    Drupal::service(MailHooks::class)->mailAlter($message);
}
