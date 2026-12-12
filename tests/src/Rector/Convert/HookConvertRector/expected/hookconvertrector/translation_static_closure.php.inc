<?php

namespace Drupal\hookconvertrector\Hook;

use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\StringTranslation\StringTranslationTrait;
/**
 * Hook implementations for hookconvertrector.
 */
class TranslationStaticClosureHooks
{
    use StringTranslationTrait;
    /**
     * Implements hook_cron().
     */
    #[Hook('cron')]
    public function cron()
    {
        $a = array_map(fn(string $s, int $n) => $this->t('Item @n: @s', [
            '@n' => $n,
            '@s' => $s,
        ]), [
            'x',
        ], [
            1,
        ]);
        $b = array_map(function ($s) {
            return $this->t('Label @s', [
                '@s' => $s,
            ]);
        }, [
            'y',
        ]);
        $c = array_map(fn($s) => $this->t('Plain @s', [
            '@s' => $s,
        ]), [
            'z',
        ]);
        $d = static fn() => 1;
        $e = new class
        {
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
        $this->t('Top level');
    }
}
