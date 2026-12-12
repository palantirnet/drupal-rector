<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class TypedReturnValidator extends ConstraintValidator {

    public function validate($value, Constraint $constraint): ?bool {
        return NULL;
    }

}
?>
-----
<?php

namespace Drupal\mymodule\Plugin\Validation\Constraint;

use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

class TypedReturnValidator extends ConstraintValidator {

    public function validate(mixed $value, Constraint $constraint): ?bool {
        return NULL;
    }

}
?>
