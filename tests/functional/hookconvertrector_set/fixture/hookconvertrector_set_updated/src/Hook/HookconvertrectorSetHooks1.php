<?php

namespace Drupal\hookconvertrector_set\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
/**
 * Hook implementations for hookconvertrector_set.
 */
class HookconvertrectorSetHooks1
{
    use StringTranslationTrait;
    /**
     * Implements hook_help().
     */
    #[Hook('help')]
    public function help($route_name, \Drupal\Core\Routing\RouteMatchInterface $route_match)
    {
        switch ($route_name) {
            case 'help.page.hookconvertrector_set':
                return '<pre>' . file_get_contents(dirname(__DIR__, 2) . '/README.md') . '</pre>';
        }
    }
    /**
     * Implements hook_form_alter().
     */
    #[Hook('form_alter')]
    public function formAlter(&$form, \Drupal\Core\Form\FormStateInterface $form_state, $form_id)
    {
        if ($form_id === 'node_form') {
            $labels = array_map(function ($item) {
                return $this->t('Item @item', [
                    '@item' => $item,
                ]);
            }, [
                'one',
                'two',
            ]);
            $form['size_hint'] = [
                '#markup' => implode(', ', $labels) . ' ' . \Drupal\Core\StringTranslation\ByteSizeMarkup::create(1048576),
            ];
        }
    }
    /**
     * Implements hook_cron().
     *
     * Also called by name from \Drupal\hookconvertrector_set\Form\ExampleForm.
     */
    #[Hook('cron')]
    public function cron()
    {
        \Drupal::state()->set('hookconvertrector_set.last_run', 0);
    }
}
