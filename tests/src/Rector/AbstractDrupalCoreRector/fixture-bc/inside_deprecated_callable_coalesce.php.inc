<?php

use Drupal\Component\Utility\DeprecationHelper;

function example($other) {
    $a = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.0.0', fn() => \NewClass::NEW_CONST, fn() => OldClass::OLD_CONST ?? NULL);
    $b = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.0.0', fn() => \NewClass::NEW_CONST, fn() => isset($other) ? OldClass::OLD_CONST : NULL);
    $c = $other ?? OldClass::OLD_CONST;
}
?>
-----
<?php

use Drupal\Component\Utility\DeprecationHelper;

function example($other) {
    $a = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.0.0', fn() => \NewClass::NEW_CONST, fn() => OldClass::OLD_CONST ?? NULL);
    $b = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.0.0', fn() => \NewClass::NEW_CONST, fn() => isset($other) ? OldClass::OLD_CONST : NULL);
    $c = $other ?? \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.0.0', fn() => \NewClass::NEW_CONST, fn() => OldClass::OLD_CONST);
}
?>
