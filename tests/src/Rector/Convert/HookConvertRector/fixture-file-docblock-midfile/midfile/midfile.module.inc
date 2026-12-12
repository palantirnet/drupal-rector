<?php

/**
 * @file
 * The midfile module file.
 */

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Implements hook_help().
 */
function midfile_help($route_name, RouteMatchInterface $route_match)
{
    return $route_name;
}
/**
 * @file
 * A second file docblock in the middle of the file.
 */

/**
 * Implements hook_form_alter().
 */
function midfile_form_alter(&$form, FormStateInterface $form_state)
{
    $form['#midfile'] = TRUE;
}
?>
-----
<?php

/**
 * @file
 * The midfile module file.
 */
use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\midfile\Hook\MidfileHooks;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;

/**
 * Implements hook_help().
 */
#[LegacyHook]
function midfile_help($route_name, RouteMatchInterface $route_match)
{
    return Drupal::service(MidfileHooks::class)->help($route_name, $route_match);
}
/**
 * @file
 * A second file docblock in the middle of the file.
 */

/**
 * Implements hook_form_alter().
 */
#[LegacyHook]
function midfile_form_alter(&$form, FormStateInterface $form_state)
{
    Drupal::service(MidfileHooks::class)->formAlter($form, $form_state);
}
?>
