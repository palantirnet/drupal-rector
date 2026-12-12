<?php

/**
 * @file
 * Mail hooks for the file docblock fixture.
 */

/**
 * Implements hook_mail_alter().
 */
function filedocblocknoimport_mail_alter(array &$message)
{
    $message['headers']['X-Filedocblock'] = 'set';
}
-----
<?php

/**
 * @file
 * Mail hooks for the file docblock fixture.
 */

/**
 * Implements hook_mail_alter().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function filedocblocknoimport_mail_alter(array &$message)
{
    \Drupal::service(\Drupal\filedocblocknoimport\Hook\MailHooks::class)->mailAlter($message);
}
