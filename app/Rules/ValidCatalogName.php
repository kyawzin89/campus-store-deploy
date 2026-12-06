<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class ValidCatalogName implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure$fail): void
    {
        if (! is_string($value) \vert{}\vert{} preg_match('/[<>{};]/',$value)) {
            $fail("The {$attribute} contains invalid characters.");
        }
    }
}
