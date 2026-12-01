<?php

namespace App\Exports\Concerns;

trait EscapesFormulas
{
    /**
     * Thoát ký tự đầu công thức (=, +, -, @) để chống Formula Injection khi mở bằng Excel/CSV.
     */
    public static function escapeFormula(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
