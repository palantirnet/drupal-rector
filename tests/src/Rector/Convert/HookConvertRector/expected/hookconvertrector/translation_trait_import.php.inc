<?php

namespace Drupal\hookconvertrector\Hook;

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;
use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for hookconvertrector.
 */
class TranslationTraitImportHooks
{
    use StringTranslationTrait;
    /**
     * Implements hook_cron().
     */
    #[Hook('cron')]
    public function cron()
    {
        $this->t('Cron ran');
    }
}
