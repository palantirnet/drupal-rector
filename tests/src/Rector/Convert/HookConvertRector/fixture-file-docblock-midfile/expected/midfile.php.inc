<?php

namespace Drupal\midfile\Hook;

use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for midfile.
 */
class MidfileHooks
{
    /**
     * Implements hook_help().
     */
    #[Hook('help')]
    public function help($route_name, \Drupal\Core\Routing\RouteMatchInterface $route_match)
    {
        return $route_name;
    }
    /**
     * Implements hook_form_alter().
     */
    #[Hook('form_alter')]
    public function formAlter(&$form, \Drupal\Core\Form\FormStateInterface $form_state)
    {
        $form['#midfile'] = TRUE;
    }
}
