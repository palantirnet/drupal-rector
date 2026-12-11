<?php

use Drupal\alreadyconverted\Hooks\ExistingHooks;

/**
 * Implements hook_cron().
 */
#[LegacyHook]
function alreadyconverted_cron() {
  \Drupal::service(ExistingHooks::class)->cron();
}

/**
 * Implements hook_entity_insert().
 */
function alreadyconverted_entity_insert($entity): void {
  \Drupal::classResolver(ExistingHooks::class)->entityInsert($entity);
}

/**
 * Implements hook_entity_update().
 */
function alreadyconverted_entity_update($entity) {
  return \Drupal::service(\Drupal\alreadyconverted\Hooks\ExistingHooks::class)->entityUpdate($entity);
}

/**
 * Implements hook_user_cancel().
 */
function alreadyconverted_user_cancel($edit, $account, $method) {
  $account->block();
}
-----
<?php

use Drupal\alreadyconverted\Hooks\ExistingHooks;

/**
 * Implements hook_cron().
 */
#[LegacyHook]
function alreadyconverted_cron() {
  \Drupal::service(ExistingHooks::class)->cron();
}

/**
 * Implements hook_entity_insert().
 */
function alreadyconverted_entity_insert($entity): void {
  \Drupal::classResolver(ExistingHooks::class)->entityInsert($entity);
}

/**
 * Implements hook_entity_update().
 */
function alreadyconverted_entity_update($entity) {
  return \Drupal::service(\Drupal\alreadyconverted\Hooks\ExistingHooks::class)->entityUpdate($entity);
}

/**
 * Implements hook_user_cancel().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function alreadyconverted_user_cancel($edit, $account, $method) {
  \Drupal::service(\Drupal\alreadyconverted\Hook\AlreadyconvertedHooks::class)->userCancel($edit, $account, $method);
}
