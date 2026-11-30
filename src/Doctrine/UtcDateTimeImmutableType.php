<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Domain\Time;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DateTimeImmutableType;
use Doctrine\DBAL\Types\Exception\InvalidFormat;

final class UtcDateTimeImmutableType extends DateTimeImmutableType
{
    public function convertToDatabaseValue(mixed $value, AbstractPlatform $platform): ?string
    {
        return parent::convertToDatabaseValue($value instanceof DateTimeImmutable ? Time::utc($value) : $value, $platform);
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof DateTimeImmutable) {
            return Time::utc($value);
        }

        $format = $platform->getDateTimeFormatString();
        $date = is_string($value) ? DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone('UTC')) : false;
        if ($date === false) {
            throw InvalidFormat::new(is_string($value) ? $value : get_debug_type($value), static::class, $format);
        }

        return $date;
    }
}
