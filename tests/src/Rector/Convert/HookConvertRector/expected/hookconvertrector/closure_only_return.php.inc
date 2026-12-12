<?php

namespace Drupal\hookconvertrector\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for hookconvertrector.
 */
class ClosureOnlyReturnHooks
{
    /**
     * Implements hook_cron().
     */
    #[Hook('cron')]
    public function cron()
    {
        array_map(function ($x) {
            return $x;
        }, [
            1,
        ]);
    }
}
