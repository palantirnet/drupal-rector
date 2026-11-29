<?php

/**
 * Implements hook_field_access().
 */
function hookconvertrector_entity_field_access($operation, $field_definition, $account, $items = NULL)
{
    return NULL;
}

/**
 * Implements hook_form_alter().
 */
function hookconvertrector_extra_form_alter(&$form, $form_state, $form_id)
{
    $form['#extra'] = TRUE;
}

/**
 * Implements hook_form_alter().
 */
function hookconvertrector_sibling_form_alter(&$form, $form_state, $form_id)
{
    $form['#sibling'] = TRUE;
}

/**
 * Implements hook_form_FORM_ID_alter().
 */
function locale_form_hookconvertrector_settings_alter(&$form, $form_state)
{
    $form['#locale'] = TRUE;
}
?>
-----
<?php

/**
 * Implements hook_field_access().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_entity_field_access($operation, $field_definition, $account, $items = NULL)
{
    return \Drupal::service(\Drupal\hookconvertrector\Hook\WrongDocblockHooks::class)->entityFieldAccess($operation, $field_definition, $account, $items);
}

/**
 * Implements hook_form_alter().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_extra_form_alter(&$form, $form_state, $form_id)
{
    \Drupal::service(\Drupal\hookconvertrector\Hook\WrongDocblockHooks::class)->extraFormAlter($form, $form_state, $form_id);
}

/**
 * Implements hook_form_alter().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_sibling_form_alter(&$form, $form_state, $form_id)
{
    \Drupal::service(\Drupal\hookconvertrector\Hook\WrongDocblockHooks::class)->siblingFormAlter($form, $form_state, $form_id);
}

/**
 * Implements hook_form_FORM_ID_alter().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function locale_form_hookconvertrector_settings_alter(&$form, $form_state)
{
    \Drupal::service(\Drupal\hookconvertrector\Hook\WrongDocblockHooks::class)->localeFormHookconvertrectorSettingsAlter($form, $form_state);
}
?>
