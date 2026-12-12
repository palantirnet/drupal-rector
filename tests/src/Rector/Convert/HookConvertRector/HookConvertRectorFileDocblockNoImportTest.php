<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;

/**
 * Without name importing the @file docblock simply stays on top of the wrapper.
 */
class HookConvertRectorFileDocblockNoImportTest extends AbstractDrupalRectorTestCase
{
    public function test(): void
    {
        $this->doTestFile(__DIR__.'/fixture-file-docblock-no-import/filedocblocknoimport/mail.module.inc');
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/configured_rule.php';
    }
}
