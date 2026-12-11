<?php

/**
 * Implements hook_cron().
 */
function hookconvertrector_cron()
{
    $a = array_map(static fn(string $s, int $n) => t('Item @n: @s', ['@n' => $n, '@s' => $s]), ['x'], [1]);
    $b = array_map(static function ($s) {
        return t('Label @s', ['@s' => $s]);
    }, ['y']);
    $c = array_map(fn($s) => t('Plain @s', ['@s' => $s]), ['z']);
    $d = static fn() => 1;
    $e = new class () {
        public function label()
        {
            return t('Inside anonymous class');
        }
    };
    $f = static function () {
        function nested_helper()
        {
            return t('Inside nested function');
        }
    };
    t('Top level');
}
?>
-----
<?php

/**
 * Implements hook_cron().
 */
#[\Drupal\Core\Hook\Attribute\LegacyHook]
function hookconvertrector_cron()
{
    return \Drupal::service(\Drupal\hookconvertrector\Hook\TranslationStaticClosureHooks::class)->cron();
}
?>
