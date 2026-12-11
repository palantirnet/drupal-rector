<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Tests\AbstractDrupalRectorTestCase;
use DrupalRector\Tests\Rector\Convert\HookConvertRector\Stub\HookClassAssertions;

/**
 * A single run together with importNames(): a fully-qualified parameter type
 * is shortened in the procedural wrapper by the name importing, but the hook
 * class must not share that node and keeps the fully-qualified name.
 */
class HookConvertRectorSingleRunFqParamsTest extends AbstractDrupalRectorTestCase
{
    use HookClassAssertions;

    public function test(): void
    {
        $this->doTestFileAndHookClass(
            __DIR__.'/fixture-single-run-fq-params/singlerun/single_run_fq_params.module.inc',
            __DIR__.'/fixture-single-run-fq-params/expected/single_run_fq_params.php.inc',
        );
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/config/single_run_import_names.php';
    }
}
