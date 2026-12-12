<?php

use Drupal\Core\File\FileSystemInterface;

class Example {
    const MODE = FileSystemInterface::EXISTS_REPLACE;
    public $mode = FileSystemInterface::EXISTS_ERROR;

    public function save($fileSystem, $src, $dst, $replace = FileSystemInterface::EXISTS_RENAME) {
        $fileSystem->copy($src, $dst, FileSystemInterface::EXISTS_RENAME);
    }
}
?>
-----
<?php

use Drupal\Core\File\FileSystemInterface;

class Example {
    const MODE = \Drupal\Core\File\FileExists::Replace;
    public $mode = \Drupal\Core\File\FileExists::Error;

    public function save($fileSystem, $src, $dst, $replace = \Drupal\Core\File\FileExists::Rename) {
        $fileSystem->copy($src, $dst, \Drupal\Core\File\FileExists::Rename);
    }
}
?>
