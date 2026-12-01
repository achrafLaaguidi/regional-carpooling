<?php

declare(strict_types=1);

namespace App\Geo;

final class Coordinates
{
    public static function decimal(mixed $value, int $max): string
    {
        if ((!is_int($value) && !is_float($value) && !is_string($value)) || !is_numeric($value)
            || !is_finite($number = (float) $value) || abs($number) > $max
        ) {
            throw new MapFailure('malformed');
        }

        return number_format($number, 6, '.', '');
    }
}
