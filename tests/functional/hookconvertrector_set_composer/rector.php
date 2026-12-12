<?php

declare(strict_types=1);

use DrupalFinder\DrupalFinder;
use DrupalRector\Set\DrupalSetList;
use Rector\Config\RectorConfig;

/*
 * The site setup from rector.php: the composer-based set, which fixes what is
 * deprecated on the installed core and turns backwards compatibility off, with
 * the HOOK_CONVERT set next to it. No LegacyHook wrappers and no services.yml
 * entries are needed, the hook classes are discovered by core.
 */
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->sets([
        DrupalSetList::COMPOSER_BASED,
        DrupalSetList::HOOK_CONVERT,
    ]);

    $drupalFinder = new DrupalFinder();
    $drupalFinder->locateRoot(__DIR__);
    $drupalRoot = $drupalFinder->getDrupalRoot();
    $rectorConfig->autoloadPaths([
        $drupalRoot.'/core',
        $drupalRoot.'/modules',
        $drupalRoot.'/profiles',
        $drupalRoot.'/themes',
    ]);

    $rectorConfig->importNames(true, false);
    $rectorConfig->importShortClasses(false);
};
