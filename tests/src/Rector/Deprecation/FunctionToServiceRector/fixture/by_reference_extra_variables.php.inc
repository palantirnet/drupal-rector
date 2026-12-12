<?php

function template_preprocess_field_gutenberg_text(array &$variables, $hook) {
  template_preprocess_field($variables, $hook);
}

function template_preprocess_field_nested(array &$variables, $hook, $suffix, array $items) {
  template_preprocess_field($variables, strtolower($hook . $suffix) . $this->prefix . $_GET['x'] . implode(',', array_map(fn ($item) => $item . $suffix, $items)) . $hook);
}
?>
-----
<?php

function template_preprocess_field_gutenberg_text(array &$variables, $hook) {
  \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.3.0', function () use (&$variables, $hook) {
      \Drupal::service('Drupal\Core\Field\FieldPreprocess')->preprocessField($variables, $hook);
  }, function () use (&$variables, $hook) {
      template_preprocess_field($variables, $hook);
  });
}

function template_preprocess_field_nested(array &$variables, $hook, $suffix, array $items) {
  \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.3.0', function () use (&$variables, $hook, $suffix, $items) {
      \Drupal::service('Drupal\Core\Field\FieldPreprocess')->preprocessField($variables, strtolower($hook . $suffix) . $this->prefix . $_GET['x'] . implode(',', array_map(fn ($item) => $item . $suffix, $items)) . $hook);
  }, function () use (&$variables, $hook, $suffix, $items) {
      template_preprocess_field($variables, strtolower($hook . $suffix) . $this->prefix . $_GET['x'] . implode(',', array_map(fn ($item) => $item . $suffix, $items)) . $hook);
  });
}
?>
