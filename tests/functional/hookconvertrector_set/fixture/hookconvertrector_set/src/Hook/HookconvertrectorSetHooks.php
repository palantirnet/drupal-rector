<?php

declare(strict_types=1);

namespace Drupal\hookconvertrector_set\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Existing hooks, in a class named like the one the rule generates.
 */
class HookconvertrectorSetHooks {

  /**
   * Implements hook_entity_presave().
   */
  #[Hook('entity_presave')]
  public function entityPresave(object $entity): void {
  }

}
