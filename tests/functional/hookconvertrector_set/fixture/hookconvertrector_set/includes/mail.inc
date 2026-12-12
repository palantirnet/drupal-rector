<?php

/**
 * @file
 * Mail hooks for the Hook convert rector set fixture.
 */

use Drupal\Core\Site\Settings;

/**
 * Implements hook_mail_alter().
 */
function hookconvertrector_set_mail_alter(array &$message) {
    $message['headers']['X-Hookconvertrector'] = Settings::get('hookconvertrector_set_header', 'set');
}
