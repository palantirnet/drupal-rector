<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class ValueReturnValidator extends ConstraintValidator {

    public function validate($value, Constraint $constraint) {
        if (!$value) {
            return NULL;
        }
        if ($value === 1) {
            return $this->check($value);
        }
    }

}
?>
-----
<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class ValueReturnValidator extends ConstraintValidator {

    public function validate(mixed $value, Constraint $constraint) {
        if (!$value) {
            return NULL;
        }
        if ($value === 1) {
            return $this->check($value);
        }
    }

}
?>
