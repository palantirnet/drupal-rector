<?php

/**
 * Implements hook_user_cancel().
 */
function collisioncase_user_cancel($edit, $account, $method)
{
    $account->block();
}
-----
<?php

/**
 * Implements hook_user_cancel().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function collisioncase_user_cancel($edit, $account, $method)
{
    \Drupal::service(\Drupal\collisioncase\Hook\CollisioncaseHooks1::class)->userCancel($edit, $account, $method);
}
