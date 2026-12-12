<?php

/**
 * Implements hook_cron().
 */
function calledbyname_cron()
{
    \Drupal::state()->set('cron', TRUE);
}

/**
 * Implements hook_user_login().
 */
function calledbyname_user_login($account)
{
    $account->save();
}

/**
 * Implements hook_user_logout().
 */
function calledbyname_user_logout($account)
{
    $account->save();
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

/**
 * Implements hook_user_login().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function calledbyname_user_login($account)
{
    \Drupal::service(\Drupal\calledbyname\Hook\CalledbynameHooks::class)->userLogin($account);
}

/**
 * Implements hook_user_logout().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function calledbyname_user_logout($account)
{
    \Drupal::service(\Drupal\calledbyname\Hook\CalledbynameHooks::class)->userLogout($account);
}
