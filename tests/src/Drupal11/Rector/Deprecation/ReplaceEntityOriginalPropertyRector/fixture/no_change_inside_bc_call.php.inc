<?php

use Drupal\Component\Utility\DeprecationHelper;

/** @var \Drupal\Core\Entity\EntityInterface $entity */
$a = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), fn () => $entity->original);
$b = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), fn () => $entity->original ?? NULL);
$c = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), fn () => isset($entity->original) ? $entity->original : NULL);
$d = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), fn () => empty($entity->original));
$e = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), function () use ($entity) { return $entity->original ?? NULL; });
$f = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), fn () => $other ?? $entity->original);
$g = DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.2', fn () => $entity->getOriginal(), function () use ($entity) {
    $value = 1;
    if ($value) {
        $value = 2;
    }
    return $entity->original;
});

?>
