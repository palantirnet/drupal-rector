<?php

/**
 * Implements hook_help().
 */
function hookconvertrector_help($route_name)
{
    return file_get_contents(__DIR__ . '/data.json') . __FILE__;
}
-----
<?php

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\hookconvertrector\Hook\SubHooks;

/**
 * Implements hook_help().
 */
#[LegacyHook]
function hookconvertrector_help($route_name)
{
    return Drupal::service(SubHooks::class)->help($route_name);
}
