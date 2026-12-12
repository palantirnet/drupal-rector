<?php

use Drupal\collisionimport\Hooks\CollisionimportHooks;
use Drupal\other\Thing as CollisionimportHooks2;
use Drupal\other\Keep;

/**
 * Implements hook_user_cancel().
 */
function collisionimport_user_cancel($edit, $account, $method)
{
    $account->block();
}
-----
<?php

use Drupal\collisionimport\Hooks\CollisionimportHooks;
use Drupal\other\Thing as CollisionimportHooks2;
use Drupal\other\Keep;

/**
 * Implements hook_user_cancel().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function collisionimport_user_cancel($edit, $account, $method)
{
    \Drupal::service(\Drupal\collisionimport\Hook\CollisionimportHooks::class)->userCancel($edit, $account, $method);
}
