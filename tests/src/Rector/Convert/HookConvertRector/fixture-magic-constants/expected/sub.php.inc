<?php

namespace Drupal\hookconvertrector\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for hookconvertrector.
 */
class SubHooks
{
    /**
     * Implements hook_help().
     */
    #[Hook('help')]
    public function help($route_name)
    {
        return file_get_contents(dirname(__DIR__, 2) . '/includes' . '/data.json') . (dirname(__DIR__, 2) . '/includes/sub.inc');
    }
}
