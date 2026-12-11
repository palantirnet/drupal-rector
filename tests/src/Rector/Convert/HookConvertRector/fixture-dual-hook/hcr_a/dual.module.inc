<?php

/**
 * Implements hook_ping().
 */
function hcr_a_sub_ping($a)
{
    return $a;
}

/**
 * Implements hook_pong().
 */
function hcr_a_sibling_pong($a)
{
    return $a;
}

/**
 * Implements hook_field_access().
 */
function hcr_a_entity_field_access($a)
{
    return $a;
}

/**
 * Implements hook_ping().
 */
function hcr_other_ping($a)
{
    return $a;
}

/**
 * Implements hook_node_presave().
 */
function hcr_a_node_presave($a)
{
    return $a;
}

/**
 * Implements hook_requirements().
 */
function hcr_a_sub_requirements($phase)
{
    return [];
}
?>
-----
<?php

/**
 * Implements hook_ping().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hcr_a_sub_ping($a)
{
    return \Drupal::service(\Drupal\hcr_a\Hook\DualHooks::class)->subPing($a);
}

/**
 * Implements hook_pong().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hcr_a_sibling_pong($a)
{
    return \Drupal::service(\Drupal\hcr_a\Hook\DualHooks::class)->siblingPong($a);
}

/**
 * Implements hook_field_access().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hcr_a_entity_field_access($a)
{
    return \Drupal::service(\Drupal\hcr_a\Hook\DualHooks::class)->entityFieldAccess($a);
}

/**
 * Implements hook_ping().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hcr_other_ping($a)
{
    return \Drupal::service(\Drupal\hcr_a\Hook\DualHooks::class)->hcrOtherPing($a);
}

/**
 * Implements hook_node_presave().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hcr_a_node_presave($a)
{
    return \Drupal::service(\Drupal\hcr_a\Hook\DualHooks::class)->nodePresave($a);
}

/**
 * Implements hook_requirements().
 */
function hcr_a_sub_requirements($phase)
{
    return [];
}
?>
