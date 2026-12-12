<?php

use Drupal\Core\File\FileSystemInterface;

#[SomeAttribute(FileSystemInterface::EXISTS_RENAME)]
class Example {
    const MODE = FileSystemInterface::EXISTS_REPLACE;
    public $mode = FileSystemInterface::EXISTS_ERROR;
    public static $modes = [FileSystemInterface::EXISTS_RENAME];

    public function __construct(private $replace = FileSystemInterface::EXISTS_RENAME) {}

    public function save($fileSystem, $src, $dst, $replace = FileSystemInterface::EXISTS_RENAME, $fn = null) {
        static $default = FileSystemInterface::EXISTS_REPLACE;
        $fn = function ($mode = FileSystemInterface::EXISTS_ERROR) {};
        $fileSystem->copy($src, $dst, FileSystemInterface::EXISTS_RENAME);
    }
}

function filefield_sources_save_file($filepath, $validators = [], $destination = FALSE, $replace = FileSystemInterface::EXISTS_RENAME) {
}

const GLOBAL_MODE = FileSystemInterface::EXISTS_ERROR;
?>
-----
<?php

use Drupal\Core\File\FileSystemInterface;

#[SomeAttribute(FileSystemInterface::EXISTS_RENAME)]
class Example {
    const MODE = FileSystemInterface::EXISTS_REPLACE;
    public $mode = FileSystemInterface::EXISTS_ERROR;
    public static $modes = [FileSystemInterface::EXISTS_RENAME];

    public function __construct(private $replace = FileSystemInterface::EXISTS_RENAME) {}

    public function save($fileSystem, $src, $dst, $replace = FileSystemInterface::EXISTS_RENAME, $fn = null) {
        static $default = FileSystemInterface::EXISTS_REPLACE;
        $fn = function ($mode = FileSystemInterface::EXISTS_ERROR) {};
        $fileSystem->copy($src, $dst, \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '10.3.0', fn() => \Drupal\Core\File\FileExists::Rename, fn() => FileSystemInterface::EXISTS_RENAME));
    }
}

function filefield_sources_save_file($filepath, $validators = [], $destination = FALSE, $replace = FileSystemInterface::EXISTS_RENAME) {
}

const GLOBAL_MODE = FileSystemInterface::EXISTS_ERROR;
?>
