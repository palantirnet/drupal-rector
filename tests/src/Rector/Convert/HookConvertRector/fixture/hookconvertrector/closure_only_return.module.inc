<?php

/**
 * Implements hook_cron().
 */
function hookconvertrector_cron()
{
    array_map(function ($x) {
        return $x;
    }, [1]);
}
?>
-----
<?php

/**
 * Implements hook_cron().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_cron()
{
    \Drupal::service(\Drupal\hookconvertrector\Hook\ClosureOnlyReturnHooks::class)->cron();
}
?>
