<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\RecordingHookConvertRector;

/**
 * Functions that already delegate to a hook class are not converted again: one
 * with a LegacyHook attribute (even when the import is missing) and one whose
 * whole body is a call on \Drupal::service() or \Drupal::classResolver().
 */
class HookConvertRectorAlreadyConvertedTest extends AbstractDrupalRectorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Drop anything a previous test left in the shared rule.
        $this->flush();
    }

    public function testDelegatingFunctionsAreLeftUntouched(): void
    {
        $this->doTestFile(__DIR__.'/fixture-already-converted/alreadyconverted.module.inc');

        $written = $this->flush();
        $this->assertSame(['AlreadyconvertedHooks.php', 'alreadyconverted.services.yml'], array_keys($written));
        $hookClass = $written['AlreadyconvertedHooks.php'];
        $this->assertStringContainsString("#[Hook('user_cancel')]", $hookClass);
        // A call on an ordinary service is a real hook that still needs converting.
        $this->assertStringContainsString("#[Hook('entity_delete')]", $hookClass);
        foreach (['cron', 'entity_insert', 'entity_update'] as $hook) {
            $this->assertStringNotContainsString("#[Hook('$hook')]", $hookClass);
        }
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
