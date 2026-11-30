<?php

use Drupal\Component\Utility\DeprecationHelper;

/** @var \Drupal\Core\Entity\EntityInterface $entity */
$a = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->original, fn () => $entity->getOriginal());
$b = $entity->original ?? NULL;

?>
-----
<?php

use Drupal\Component\Utility\DeprecationHelper;

/** @var \Drupal\Core\Entity\EntityInterface $entity */
$a = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => $entity->getOriginal(), fn() => $entity->original), fn () => $entity->getOriginal());
$b = \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2.0', fn() => $entity->getOriginal(), fn() => $entity->original) ?? NULL;

?>
