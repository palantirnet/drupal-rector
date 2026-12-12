<?php

namespace Drupal\hookconvertrector\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for hookconvertrector.
 */
class ClosureAndOwnReturnHooks
{
    /**
     * Implements hook_help().
     */
    #[Hook('help')]
    public function help($route_name)
    {
        $f = function () {
            return 1;
        };
        if ($route_name) {
            return $f();
        }
    }
}
