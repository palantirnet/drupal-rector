<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\CapturingHookConvertRector;
use Rector\PhpParser\Printer\BetterStandardPrinter;

/**
 * A wrong "Implements hook_…()" doxygen must not produce a hook for a module
 * that does not exist.
 *
 * hookconvertrector_entity_field_access() documents hook_field_access(), so
 * the doxygen alone points to a hookconvertrector_entity module. That module
 * does not exist, so the hook name comes from the function name. A real
 * submodule (hookconvertrector_extra), a neighbouring module
 * (hookconvertrector_sibling) and another module (locale) keep their
 * module argument.
 */
class HookConvertRectorWrongDocblockTest extends AbstractDrupalRectorTestCase
{
    public function test(): void
    {
        $this->doTestFile(__DIR__.'/fixture-wrong-docblock/hookconvertrector/wrong_docblock.module.inc');

        $hookClass = $this->make(CapturingHookConvertRector::class)->printHookClass($this->make(BetterStandardPrinter::class));

        $this->assertStringContainsString("#[Hook('entity_field_access')]", $hookClass);
        $this->assertStringNotContainsString('hookconvertrector_entity', $hookClass);
        $this->assertStringContainsString("#[Hook('form_alter', module: 'hookconvertrector_extra')]", $hookClass);
        $this->assertStringContainsString("#[Hook('form_hookconvertrector_settings_alter', module: 'locale')]", $hookClass);
        $this->assertStringContainsString("#[Hook('form_alter', module: 'hookconvertrector_sibling')]", $hookClass);
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/capturing_rule.php';
    }
}
