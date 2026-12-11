<?php

views_add_contextual_links($element, 'view', $display_id);
?>
-----
<?php

\Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.4.0', function () use (&$element, $display_id) {
    \Drupal::service(\Drupal\views\ContextualLinksHelper::class)->addLinks($element, 'view', $display_id);
}, function () use (&$element, $display_id) {
    views_add_contextual_links($element, 'view', $display_id);
});
?>
