<?php

/**
 * Implements hook_cron().
 */
function calledbyname_cron()
{
    \Drupal::state()->set('cron', TRUE);
}

/**
 * Implements hook_user_cancel().
 */
function calledbyname_user_cancel($edit, $account, $method)
{
    $account->block();
}
-----
<?php

/**
 * Implements hook_cron().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function calledbyname_cron()
{
    \Drupal::service(\Drupal\calledbyname\Hook\CalledbynameHooks::class)->cron();
}
