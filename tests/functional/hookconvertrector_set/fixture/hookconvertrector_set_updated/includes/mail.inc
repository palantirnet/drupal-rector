<?php

/**
 * @file
 * Mail hooks for the Hook convert rector set fixture.
 */
use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\hookconvertrector_set\Hook\MailHooks;
use Drupal\Core\Site\Settings;

/**
 * Implements hook_mail_alter().
 */
#[LegacyHook]
function hookconvertrector_set_mail_alter(array &$message) {
    \Drupal::service(MailHooks::class)->mailAlter($message);
}
