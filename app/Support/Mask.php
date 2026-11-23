<?php

namespace App\Support;

class Mask
{
    // Keep only the last $visible characters: 2021-12345 -> *******345
    public static function id(?string $value, int $visible = 3): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $len = mb_strlen($value);
        if ($len <= $visible) {
            return str_repeat('*', $len);
        }
        return str_repeat('*', $len - $visible) . mb_substr($value, -$visible);
    }
}