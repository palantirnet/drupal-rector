<?php

namespace Drupal\hookconvertrector_set_composer\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
/**
 * Hook implementations for hookconvertrector_set_composer.
 */
class HookconvertrectorSetComposerHooks
{
    use StringTranslationTrait;
    /**
     * Implements hook_form_alter().
     */
    #[Hook('form_alter')]
    public function formAlter(&$form, \Drupal\Core\Form\FormStateInterface $form_state, $form_id)
    {
        $form['size_hint'] = [
            '#markup' => \Drupal\Core\StringTranslation\ByteSizeMarkup::create(1048576),
        ];
    }
    /**
     * Implements hook_cron().
     *
     * Also called by name from \Drupal\hookconvertrector_set_composer\Form\ExampleForm.
     */
    #[Hook('cron')]
    public function cron()
    {
        \Drupal::state()->set('hookconvertrector_set_composer.last_run', 0);
    }
    /**
     * Implements hook_page_top().
     */
    #[Hook('page_top')]
    public function pageTop(array &$page_top)
    {
        $page_top['hookconvertrector_set_composer'] = [
            '#markup' => $this->t('Welcome'),
        ];
    }
}
