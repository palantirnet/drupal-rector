<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\HookClassAssertions;

/**
 * The @file docblock belongs to the procedural file: it stays at the top, above
 * the imports, and does not travel into the hook class.
 */
class HookConvertRectorFileDocblockTest extends AbstractDrupalRectorTestCase
{
    use HookClassAssertions;

    public function test(): void
    {
        $this->doTestFileAndHookClass(
            __DIR__.'/fixture-file-docblock/filedocblock/mail.module.inc',
            __DIR__.'/fixture-file-docblock/expected/mail.php.inc',
        );
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/import_names_rule.php';
    }
}
