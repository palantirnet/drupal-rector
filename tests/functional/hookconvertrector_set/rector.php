<?php

declare(strict_types=1);

use DrupalFinder\DrupalFinder;
use DrupalRector\Services\DrupalRectorSettings;
use DrupalRector\Set\Drupal10SetList;
use DrupalRector\Set\Drupal11SetList;
use DrupalRector\Set\DrupalSetList;
use Rector\Config\RectorConfig;

/*
 * The contrib setup from rector.contrib.php, with the HOOK_CONVERT set next to
 * the deprecation sets so that deprecated calls inside a hook body are fixed in
 * the same run, before the body moves into the hook class.
 *
 * The minimum supported core is below 11.1 and backwards compatibility is on,
 * so every converted hook keeps a #[LegacyHook] wrapper and the hook class is
 * registered in the services.yml file.
 */
return static function (RectorConfig $rectorConfig): void {
    $rectorConfig->sets([
        Drupal10SetList::DRUPAL_10,
        Drupal11SetList::DRUPAL_11,
        DrupalSetList::HOOK_CONVERT,
    ]);
    $rectorConfig->singleton(DrupalRectorSettings::class, fn () => (new DrupalRectorSettings())
        ->enableBackwardCompatibility()
        ->setMinimumCoreVersionSupported('10.3.0')
    );

    $drupalFinder = new DrupalFinder();
    $drupalFinder->locateRoot(__DIR__);
    $drupalRoot = $drupalFinder->getDrupalRoot();
    $rectorConfig->autoloadPaths([
        $drupalRoot.'/core',
        $drupalRoot.'/modules',
        $drupalRoot.'/profiles',
        $drupalRoot.'/themes',
    ]);

    $rectorConfig->skip(['*/upgrade_status/tests/modules/*']);
    $rectorConfig->fileExtensions(['php', 'module', 'theme', 'install', 'profile', 'inc', 'engine']);
    $rectorConfig->importNames(true, false);
    $rectorConfig->importShortClasses(false);
};
