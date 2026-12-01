<?php

declare(strict_types=1);

namespace App\Exception;

/** Persisted data violates an invariant. Do not retry or treat this as ordinary unavailability. */
final class InconsistentTripData extends \RuntimeException
{
}
