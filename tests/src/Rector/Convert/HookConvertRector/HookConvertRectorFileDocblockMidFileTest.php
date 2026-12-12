<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\HookClassAssertions;

/**
 * A second @file docblock in the middle of the file is not the file docblock: the
 * imports stay at the top with the existing ones.
 */
class HookConvertRectorFileDocblockMidFileTest extends AbstractDrupalRectorTestCase
{
    use HookClassAssertions;

    public function test(): void
    {
        $this->doTestFileAndHookClass(
            __DIR__.'/fixture-file-docblock-midfile/midfile/midfile.module.inc',
            __DIR__.'/fixture-file-docblock-midfile/expected/midfile.php.inc',
        );
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/import_names_rule.php';
    }
}
