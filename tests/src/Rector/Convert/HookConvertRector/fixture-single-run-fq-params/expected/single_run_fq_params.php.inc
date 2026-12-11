<?php

namespace Drupal\singlerun\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for singlerun.
 */
class SingleRunFqParamsHooks
{
    /**
     * Implements hook_form_FORM_ID_alter().
     */
    #[Hook('form_filter_format_form_alter')]
    public function formFilterFormatFormAlter(&$form, \Drupal\Core\Form\FormStateInterface $form_state, $form_id): void
    {
        $form['#attached']['library'][] = 'singlerun/library';
    }
}
