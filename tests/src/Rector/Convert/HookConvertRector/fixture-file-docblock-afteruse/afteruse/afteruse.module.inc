<?php

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\afteruse\Hook\AfteruseHooks;
/**
 * @file
 * Support module with the file docblock after the imports.
 */

/**
 * Implements hook_mail_alter().
 */
function afteruse_mail_alter(array &$message)
{
    $message['headers']['X-Afteruse'] = 'set';
}
?>
-----
<?php

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\afteruse\Hook\AfteruseHooks;
/**
 * @file
 * Support module with the file docblock after the imports.
 */

/**
 * Implements hook_mail_alter().
 */
#[LegacyHook]
function afteruse_mail_alter(array &$message)
{
    Drupal::service(AfteruseHooks::class)->mailAlter($message);
}
?>
