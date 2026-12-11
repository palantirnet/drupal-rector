<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\RecordingHookConvertRector;

/**
 * The generated hook class must not collide with an existing file that differs
 * only in case, nor with an import of the .module file that has its name.
 */
class HookConvertRectorClassCollisionTest extends AbstractDrupalRectorTestCase
{
    private const FIXTURES = __DIR__.'/fixture-class-collision';

    protected function setUp(): void
    {
        parent::setUp();
        // Drop anything a previous test left in the shared rule.
        $this->flush();
    }

    public function testExistingFileWithOtherCasingGetsNumericSuffix(): void
    {
        $this->doTestFile(self::FIXTURES.'/case/collisioncase.module.inc');

        $written = $this->flush();
        $this->assertSame(['CollisioncaseHooks1.php', 'collisioncase.services.yml'], array_keys($written));
    }

    public function testImportNamedLikeTheHookClassIsNotCopied(): void
    {
        $this->doTestFile(self::FIXTURES.'/import/collisionimport.module.inc');

        $written = $this->flush();
        $hookClass = $written['CollisionimportHooks.php'];
        $this->assertStringContainsString('use Drupal\\other\\Keep;', $hookClass);
        $this->assertStringNotContainsString('use Drupal\\collisionimport\\Hooks\\CollisionimportHooks;', $hookClass);
        $this->assertStringContainsString('class CollisionimportHooks', $hookClass);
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
