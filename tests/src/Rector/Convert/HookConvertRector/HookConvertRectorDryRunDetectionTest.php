<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Rector\Convert\HookConvertRector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * HookConvertRector writes files itself, so it has to notice a dry run.
 */
class HookConvertRectorDryRunDetectionTest extends TestCase
{
    /**
     * @param array<string> $argv
     */
    #[DataProvider('provideArgv')]
    public function testIsDryRunArgv(array $argv, bool $expected): void
    {
        $this->assertSame($expected, HookConvertRector::isDryRunArgv($argv));
    }

    /**
     * @return iterable<string, array{array<string>, bool}>
     */
    public static function provideArgv(): iterable
    {
        yield 'long flag' => [['rector', 'process', '--dry-run'], true];
        yield 'short flag' => [['rector', 'process', '-n'], true];
        yield 'short flag before path' => [['rector', 'process', '-n', 'web/modules/custom'], true];
        yield 'no flag' => [['rector', 'process'], false];
        yield 'other flag' => [['rector', 'process', '--no-diffs'], false];
        yield 'no-progress-bar' => [['rector', 'process', '--no-progress-bar'], false];
    }
}
