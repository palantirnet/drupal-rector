<?php

declare(strict_types=1);

namespace Drupal\hookconvertrector_set\Hook;

use Drupal\Core\Hook\Attribute\Hook;

/**
 * Existing page hooks.
 */
class PageHooks {

  /**
   * Implements hook_page_attachments_alter().
   */
  #[Hook('page_attachments_alter')]
  public function pageAttachmentsAlter(array &$page): void {
    $page['#attached']['library'][] = 'hookconvertrector_set/page';
  }

}
