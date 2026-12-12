<?php

namespace Drupal\hookconvertrector_set_composer\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Example form that runs the cron hook by name.
 */
class ExampleForm extends FormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'hookconvertrector_set_composer_example';
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    hookconvertrector_set_composer_cron();
  }

}
