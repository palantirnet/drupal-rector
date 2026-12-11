<?php

/**
 * Implements hook_help().
 */
function hookconvertrector_help($route_name)
{
    $readme = file_get_contents(__DIR__ . '/README.md');
    $loader = static fn () => basename(__FILE__) . __DIR__;
    $anon = new class() {
        public function dir() {
            return __DIR__;
        }
    };
    return $readme . __FUNCTION__ . $loader() . $anon->dir();
}
?>
-----
<?php

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\hookconvertrector\Hook\MagicConstantsHooks;

/**
 * Implements hook_help().
 */
#[LegacyHook]
function hookconvertrector_help($route_name)
{
    return Drupal::service(MagicConstantsHooks::class)->help($route_name);
}
