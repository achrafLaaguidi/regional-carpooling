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
}
