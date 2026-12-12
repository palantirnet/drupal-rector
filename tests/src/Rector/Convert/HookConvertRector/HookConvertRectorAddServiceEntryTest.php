<?php

declare(strict_types=1);

namespace DrupalRector\Tests\Rector\Convert\HookConvertRector;

use DrupalRector\Rector\Convert\HookConvertRector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * The services.yml entry is added as text and must always leave valid YAML.
 */
class HookConvertRectorAddServiceEntryTest extends TestCase
{
    private const CLASS_NAME = 'Drupal\\mod\\Hook\\ModHooks';

    #[DataProvider('provideCases')]
    public function testEntryIsAddedAndYamlIsValid(string $existing, string $expected): void
    {
        $result = HookConvertRector::addServiceEntry($existing, self::CLASS_NAME);
        $this->assertSame($expected, $result);
        $parsed = Yaml::parse((string) $result, Yaml::PARSE_CUSTOM_TAGS);
        $this->assertSame(
            ['class' => self::CLASS_NAME, 'autowire' => true],
            $parsed['services'][self::CLASS_NAME],
        );
    }

    public static function provideCases(): \Iterator
    {
        $entry = static fn (string $i, string $step = '  '): string => "$i".self::CLASS_NAME.":\n$i{$step}class: ".self::CLASS_NAME."\n$i{$step}autowire: true\n";
        yield 'two space indent' => [
            "services:\n  mod.a:\n    class: A\n",
            "services:\n  mod.a:\n    class: A\n\n".$entry('  '),
        ];
        yield 'four space indent' => [
            "services:\n    mod.a:\n        class: A\n",
            "services:\n    mod.a:\n        class: A\n\n".$entry('    ', '    '),
        ];
        yield 'four space indent with two space nesting' => [
            "services:\n    mod.a:\n      class: A\n",
            "services:\n    mod.a:\n      class: A\n\n".$entry('    ', '  '),
        ];
        yield 'two space indent with four space nesting' => [
            "services:\n  mod.a:\n      class: A\n",
            "services:\n  mod.a:\n      class: A\n\n".$entry('  ', '    '),
        ];
        yield 'nesting step follows the first entry, not later ones' => [
            "services:\n    mod.a:\n      class: A\n    mod.b:\n        class: B\n",
            "services:\n    mod.a:\n      class: A\n    mod.b:\n        class: B\n\n".$entry('    ', '  '),
        ];
        yield 'first entry is a flow mapping' => [
            "services:\n    mod.a: {class: A}\n    mod.b:\n        class: B\n",
            "services:\n    mod.a: {class: A}\n    mod.b:\n        class: B\n\n".$entry('    ', '    '),
        ];
        yield 'first entry is null' => [
            "services:\n  mod.a: ~\n",
            "services:\n  mod.a: ~\n\n".$entry('  '),
        ];
        yield 'four space first entry without children' => [
            "services:\n    mod.a: {class: A}\n",
            "services:\n    mod.a: {class: A}\n\n".$entry('    ', '    '),
        ];
        yield 'comment between entry and its first child' => [
            "services:\n    mod.a:\n        # about A\n        class: A\n",
            "services:\n    mod.a:\n        # about A\n        class: A\n\n".$entry('    ', '    '),
        ];
        yield 'empty flow mapping' => [
            "services: {}\n",
            "services:\n".$entry('  '),
        ];
        yield 'empty flow mapping with comment' => [
            "services: {} # none yet\n",
            "services: # none yet\n".$entry('  '),
        ];
        yield 'null tilde' => [
            "services: ~\n",
            "services:\n".$entry('  '),
        ];
        yield 'nothing under services' => [
            "services:\n",
            "services:\n".$entry('  '),
        ];
        yield 'no trailing newline' => [
            "services:\n  mod.a:\n    class: A",
            "services:\n  mod.a:\n    class: A\n\n".$entry('  '),
        ];
        yield 'empty file' => [
            '',
            "services:\n".$entry('  '),
        ];
        yield 'comment only file' => [
            "# Nothing here yet.\n",
            "# Nothing here yet.\n\nservices:\n".$entry('  '),
        ];
        yield 'section after services' => [
            "services:\n  mod.a:\n    class: A\nparameters:\n  foo: bar\n",
            "services:\n  mod.a:\n    class: A\n\n".$entry('  ')."parameters:\n  foo: bar\n",
        ];
        yield 'custom tags' => [
            "services:\n  mod.a:\n    class: A\n    arguments: [!tagged_locator { tag: mod.b }, !service_closure '@mod.c']\n  mod.d:\n    class: D\n    arguments: [!tagged_iterator mod.e]\n",
            "services:\n  mod.a:\n    class: A\n    arguments: [!tagged_locator { tag: mod.b }, !service_closure '@mod.c']\n  mod.d:\n    class: D\n    arguments: [!tagged_iterator mod.e]\n\n".$entry('  '),
        ];
        yield 'trailing comment of the last entry' => [
            "services:\n  mod.a:\n    tags:\n      - { name: access_check }\n      # named in SomeSubscriber\n",
            "services:\n  mod.a:\n    tags:\n      - { name: access_check }\n      # named in SomeSubscriber\n\n".$entry('  '),
        ];
        yield 'trailing comment at entry indent' => [
            "services:\n  mod.a:\n    class: A\n  # mod.b:\n  #   class: B\n",
            "services:\n  mod.a:\n    class: A\n  # mod.b:\n  #   class: B\n\n".$entry('  '),
        ];
        yield 'trailing comment before another section' => [
            "services:\n  mod.a:\n    class: A\n    # about A\n\n# Parameters follow.\nparameters:\n  foo: bar\n",
            "services:\n  mod.a:\n    class: A\n    # about A\n\n".$entry('  ')."\n# Parameters follow.\nparameters:\n  foo: bar\n",
        ];
        yield 'parameters only' => [
            "parameters:\n  foo: bar\n",
            "parameters:\n  foo: bar\n\nservices:\n".$entry('  '),
        ];
    }

    public function testAlreadyRegisteredEntryIsKeptRegardlessOfIndent(): void
    {
        $existing = "services:\n    ".self::CLASS_NAME.":\n        class: ".self::CLASS_NAME."\n";
        $this->assertSame($existing, HookConvertRector::addServiceEntry($existing, self::CLASS_NAME));
    }

    public function testUnextendableServicesValueLeavesFileAlone(): void
    {
        $this->assertNull(HookConvertRector::addServiceEntry("services: []\n", self::CLASS_NAME));
    }
}
