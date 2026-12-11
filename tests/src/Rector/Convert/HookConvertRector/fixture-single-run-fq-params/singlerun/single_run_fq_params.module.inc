<?php

/**
 * Implements hook_form_FORM_ID_alter().
 */
function singlerun_form_filter_format_form_alter(&$form, \Drupal\Core\Form\FormStateInterface $form_state, $form_id): void
{
    $form['#attached']['library'][] = 'singlerun/library';
}
?>
-----
<?php

use Drupal\Core\Hook\Attribute\LegacyHook;
use Drupal\Core\Form\FormStateInterface;
use Drupal\singlerun\Hook\SingleRunFqParamsHooks;

/**
 * Implements hook_form_FORM_ID_alter().
 */
#[LegacyHook]
function singlerun_form_filter_format_form_alter(&$form, FormStateInterface $form_state, $form_id): void
{
    Drupal::service(SingleRunFqParamsHooks::class)->formFilterFormatFormAlter($form, $form_state, $form_id);
}
