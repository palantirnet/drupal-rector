<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\HookClassAssertions;

/**
 * The body of a hook moves to src/Hook, so __DIR__ and __FILE__ in it must
 * keep pointing at the original file.
 */
class HookConvertRectorMagicConstantsTest extends AbstractDrupalRectorTestCase
{
    use HookClassAssertions;

    public function test(): void
    {
        $this->doTestFileAndHookClass(
            __DIR__.'/fixture-magic-constants/hookconvertrector/magic_constants.module.inc',
            __DIR__.'/fixture-magic-constants/expected/magic_constants.php.inc',
        );
    }

    public function testHookInSubdirectory(): void
    {
        $this->doTestFileAndHookClass(
            __DIR__.'/fixture-magic-constants/hookconvertrector/includes/sub.inc.inc',
            __DIR__.'/fixture-magic-constants/expected/sub.php.inc',
        );
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/import_names_rule.php';
    }
}
