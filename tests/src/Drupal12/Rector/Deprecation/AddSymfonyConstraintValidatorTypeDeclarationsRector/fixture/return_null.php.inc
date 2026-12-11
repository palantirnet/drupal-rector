<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class NullReturnValidator extends ConstraintValidator {

    public function validate($field, Constraint $constraint) {
        if (!isset($field->value)) {
            return NULL;
        }
        foreach ($field as $item) {
            if ($item === 1) {
                return null;
            }
        }
        return;
    }

    public function initialize($context) {
        return NULL;
    }

}
?>
-----
<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class NullReturnValidator extends ConstraintValidator {

    public function validate(mixed $field, Constraint $constraint): void {
        if (!isset($field->value)) {
            return;
        }
        foreach ($field as $item) {
            if ($item === 1) {
                return;
            }
        }
        return;
    }

    public function initialize($context): void {
        return;
    }

}
?>
