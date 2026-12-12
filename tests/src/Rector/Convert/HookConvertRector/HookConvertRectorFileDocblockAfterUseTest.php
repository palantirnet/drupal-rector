<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\HookClassAssertions;

/**
 * An @file docblock after the imports keeps the existing LegacyHook import
 * without a duplicate.
 */
class HookConvertRectorFileDocblockAfterUseTest extends AbstractDrupalRectorTestCase
{
    use HookClassAssertions;

    public function test(): void
    {
        $this->doTestFileAndHookClass(
            __DIR__.'/fixture-file-docblock-afteruse/afteruse/afteruse.module.inc',
            __DIR__.'/fixture-file-docblock-afteruse/expected/afteruse.php.inc',
        );
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/import_names_rule.php';
    }
}
