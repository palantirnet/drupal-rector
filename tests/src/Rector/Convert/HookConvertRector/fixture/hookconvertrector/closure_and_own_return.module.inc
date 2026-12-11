<?php

/**
 * Implements hook_help().
 */
function hookconvertrector_help($route_name)
{
    $f = function () {
        return 1;
    };
    if ($route_name) {
        return $f();
    }
}
?>
-----
<?php

/**
 * Implements hook_help().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_help($route_name)
{
    return \Drupal::service(\Drupal\hookconvertrector\Hook\ClosureAndOwnReturnHooks::class)->help($route_name);
}
?>
