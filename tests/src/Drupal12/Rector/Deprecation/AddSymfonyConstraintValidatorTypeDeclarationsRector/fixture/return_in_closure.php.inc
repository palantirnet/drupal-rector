<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class ClosureReturnValidator extends ConstraintValidator {

    public function validate($value, Constraint $constraint) {
        $ids = array_map(function ($item) {
            return $item->id();
        }, $value);
        $first = array_filter($ids, fn ($id) => $id !== NULL);
        $anon = new class {
            public function get() {
                return 1;
            }
        };
        if (!$ids) {
            return NULL;
        }
    }

}
?>
-----
<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class ClosureReturnValidator extends ConstraintValidator {

    public function validate(mixed $value, Constraint $constraint): void {
        $ids = array_map(function ($item) {
            return $item->id();
        }, $value);
        $first = array_filter($ids, fn ($id) => $id !== NULL);
        $anon = new class {
            public function get() {
                return 1;
            }
        };
        if (!$ids) {
            return;
        }
    }

}
?>
