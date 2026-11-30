<?php

/**
 * Implements hook_prefix_baz_qux().
 */
function hcr_prefix_baz_qux($a)
{
    return $a;
}
?>
-----
<?php

/**
 * Implements hook_prefix_baz_qux().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hcr_prefix_baz_qux($a)
{
    return \Drupal::service(\Drupal\hcr_prefix\Hook\PrefixHooks::class)->bazQux($a);
}
?>
