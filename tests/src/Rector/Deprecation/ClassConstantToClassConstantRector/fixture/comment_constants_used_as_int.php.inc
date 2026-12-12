<?php

use Drupal\comment\Plugin\Field\FieldType\CommentItemInterface;

function comment_status(): int {
    return CommentItemInterface::OPEN;
}

$element['status'][CommentItemInterface::HIDDEN]['#access'] = TRUE;
?>
-----
<?php

use Drupal\comment\Plugin\Field\FieldType\CommentItemInterface;

function comment_status(): int {
    return \Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.4.0', fn() => \Drupal\comment\CommentingStatus::Open->value, fn() => CommentItemInterface::OPEN);
}

$element['status'][\Drupal\Component\Utility\DeprecationHelper::backwardsCompatibleCall(\Drupal::VERSION, '11.4.0', fn() => \Drupal\comment\CommentingStatus::Hidden->value, fn() => CommentItemInterface::HIDDEN)]['#access'] = TRUE;
?>
