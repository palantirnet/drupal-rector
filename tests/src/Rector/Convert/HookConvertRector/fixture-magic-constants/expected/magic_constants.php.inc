<?php

namespace Drupal\hookconvertrector\Hook;

use Drupal\Core\Hook\Attribute\Hook;
/**
 * Hook implementations for hookconvertrector.
 */
class MagicConstantsHooks
{
    /**
     * Implements hook_help().
     */
    #[Hook('help')]
    public function help($route_name)
    {
        $readme = file_get_contents(dirname(__DIR__, 2) . '/README.md');
        $loader = static fn() => basename(dirname(__DIR__, 2) . '/magic_constants.module') . dirname(__DIR__, 2);
        $anon = new class
        {
            public function dir()
            {
                return dirname(__DIR__, 2);
            }
        };
        return $readme . 'hookconvertrector_help' . $loader() . $anon->dir();
    }
}
