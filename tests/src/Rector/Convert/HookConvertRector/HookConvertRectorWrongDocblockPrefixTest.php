<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\CapturingHookConvertRector;
use Rector\PhpParser\Printer\BetterStandardPrinter;

/**
 * A wrong docblock that matches a module name shorter than the current one.
 *
 * In module hcr_prefix, hcr_prefix_baz_qux() documents hook_prefix_baz_qux(),
 * so the doxygen alone points to a module "hcr" that does not exist. Core
 * attributes the function to hcr_prefix, so there is no module argument.
 */
class HookConvertRectorWrongDocblockPrefixTest extends AbstractDrupalRectorTestCase
{
    public function test(): void
    {
        $this->doTestFile(__DIR__.'/fixture-wrong-docblock-prefix/hcr_prefix/prefix.module.inc');

        $hookClass = $this->make(CapturingHookConvertRector::class)->printHookClass($this->make(BetterStandardPrinter::class));

        $this->assertStringContainsString("#[Hook('baz_qux')]", $hookClass);
        $this->assertStringNotContainsString('module:', $hookClass);
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/capturing_rule.php';
    }
}
