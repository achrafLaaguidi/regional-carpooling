<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;

final class Time
{
    public static function utc(DateTimeImmutable $date): DateTimeImmutable
    {
        $date = $date->setTimezone(new DateTimeZone('UTC'));

        return $date->setTime((int) $date->format('H'), (int) $date->format('i'), (int) $date->format('s'));
    }

    public static function casablancaInput(?string $value): ?DateTimeImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:iP', $value);
        if ($date === false || $date->setTimezone(new DateTimeZone('Africa/Casablanca'))->format('Y-m-d\TH:iP') !== $value) {
            throw new \InvalidArgumentException('Invalid Casablanca time or offset.');
        }

        return $date;
    }
}
