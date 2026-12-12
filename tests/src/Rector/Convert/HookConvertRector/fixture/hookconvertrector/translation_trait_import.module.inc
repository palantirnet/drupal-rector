<?php

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Implements hook_cron().
 */
function hookconvertrector_cron()
{
    t('Cron ran');
}
?>
-----
<?php

use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\Core\Url;

/**
 * Implements hook_cron().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_cron()
{
    \Drupal::service(\Drupal\hookconvertrector\Hook\TranslationTraitImportHooks::class)->cron();
}
?>
