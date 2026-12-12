<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Services\DrupalRectorSettings;
use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\RecordingHookConvertRector;

/**
 * Without a LegacyHook wrapper the @file docblock must stay in the procedural
 * file, also when the function that carried it is removed, and must not end up
 * in the hook class.
 */
class HookConvertRectorFileDocblockNoWrapperTest extends AbstractDrupalRectorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->flush();
        $this->make(DrupalRectorSettings::class)->setMinimumCoreVersionSupported('11.1.0');
    }

    public function test(): void
    {
        $this->doTestFile(__DIR__.'/fixture-file-docblock-no-wrapper/filedocblocknowrapper/mail.module.inc');

        $written = $this->flush();
        $this->assertSame(['MailHooks.php'], array_keys($written));
        $this->assertStringNotContainsString('@file', $written['MailHooks.php']);
        $this->assertStringContainsString("#[Hook('mail_alter')]", $written['MailHooks.php']);
        $this->assertStringContainsString("#[Hook('cron')]", $written['MailHooks.php']);
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/recording_rule.php';
    }

    /**
     * @return array<string, string>
     */
    private function flush(): array
    {
        return $this->make(RecordingHookConvertRector::class)->flush();
    }
}
