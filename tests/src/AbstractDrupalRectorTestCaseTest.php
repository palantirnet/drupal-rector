<?php

declare(strict_types=1);

namespace DrupalRector\Tests;

use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Reflection\ReflectionProviderStaticAccessor;
use PHPStan\Testing\PHPStanTestCase;
use Rector\NodeTypeResolver\DependencyInjection\PHPStanServicesFactory;

class AbstractDrupalRectorTestCaseTest extends AbstractDrupalRectorTestCase
{
    /**
     * PHPStan's rule tests share the process with the Rector tests, in any order.
     */
    public function testSetUpRestoresTheReflectionProviderOfRector(): void
    {
        $rectorProvider = static::getContainer()->get(PHPStanServicesFactory::class)
            ->getContainer()
            ->getByType(ReflectionProvider::class);

        PHPStanTestCase::getContainer();
        self::assertNotSame($rectorProvider, ReflectionProviderStaticAccessor::getInstance());

        $this->setUp();
        self::assertSame($rectorProvider, ReflectionProviderStaticAccessor::getInstance());
    }

    public function provideConfigFilePath(): string
    {
        return __DIR__.'/Drupal11/Rector/Deprecation/RemoveSetUriCallbackRector/config/configured_rule.php';
    }
}
