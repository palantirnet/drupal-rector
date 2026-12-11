<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\CapturingHookConvertRector;
use Rector\PhpParser\Printer\BetterStandardPrinter;

/**
 * Converted hooks keep the hook ownership of the unconverted function.
 *
 * Drupal 11.3+ attributes a procedural hook function to the module that owns
 * the file, older versions to the module named in the function name. When the
 * doxygen names another module that exists near the current module, both
 * readings are emitted. Otherwise the doxygen is either right, names no real
 * module, or the function belongs to another module altogether.
 */
class HookConvertRectorDualHookTest extends AbstractDrupalRectorTestCase
{
    public function test(): void
    {
        $this->doTestFile(__DIR__.'/fixture-dual-hook/hcr_a/dual.module.inc');

        $hookClass = $this->make(CapturingHookConvertRector::class)->printHookClass($this->make(BetterStandardPrinter::class));

        // A submodule inside the current module: both readings.
        $this->assertStringContainsString("#[Hook('sub_ping')]\n    #[Hook('ping', module: 'hcr_a_sub')]", $hookClass);
        // A sibling module next to the current module: both readings.
        $this->assertStringContainsString("#[Hook('sibling_pong')]\n    #[Hook('pong', module: 'hcr_a_sibling')]", $hookClass);
        // The documented module does not exist: only the current module.
        $this->assertStringContainsString("#[Hook('entity_field_access')]\n", $hookClass);
        $this->assertStringNotContainsString('hcr_a_entity', $hookClass);
        // The function does not start with the current module name.
        $this->assertStringContainsString("#[Hook('ping', module: 'hcr_other')]", $hookClass);
        // The current module matches the doxygen directly.
        $this->assertStringContainsString("#[Hook('node_presave')]", $hookClass);
        // hook_requirements() stays procedural.
        $this->assertStringNotContainsString('requirements', $hookClass);
        $this->assertSame(7, substr_count($hookClass, '#[Hook('));
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/capturing_rule.php';
    }
}
