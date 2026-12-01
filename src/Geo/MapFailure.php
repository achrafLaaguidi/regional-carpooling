<?php

declare(strict_types=1);

namespace App\Geo;

final class MapFailure extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $retryAfter = 0,
    ) {
        parent::__construct($reason);
    }
}
