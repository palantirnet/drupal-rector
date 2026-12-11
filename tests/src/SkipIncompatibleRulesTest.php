<?php

declare(strict_types=1);

namespace DrupalRector\Tests;

use PHPUnit\Framework\TestCase;
use Rector\Config\RectorConfig;
use Rector\Configuration\Option;
use Rector\Configuration\Parameter\SimpleParameterProvider;

final class SkipIncompatibleRulesTest extends TestCase
{
    public function testEverySkippedRuleIsAlsoRegistered(): void
    {
        SimpleParameterProvider::setParameter(Option::SKIPPED_RECTOR_RULES, []);
        SimpleParameterProvider::setParameter(Option::REGISTERED_RECTOR_RULES, []);

        (new RectorConfig())->import(__DIR__.'/../../config/drupal-skip-incompatible-rules.php');

        $skipped = SimpleParameterProvider::provideArrayParameter(Option::SKIPPED_RECTOR_RULES);
        $registered = SimpleParameterProvider::provideArrayParameter(Option::REGISTERED_RECTOR_RULES);

        $this->assertNotEmpty($skipped);
        // Otherwise Rector reports "skipped rules are never registered".
        $this->assertSame([], array_values(array_diff($skipped, $registered)));
    }
}
