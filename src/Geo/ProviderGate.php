<?php

declare(strict_types=1);

namespace App\Geo;

interface ProviderGate
{
    public function run(string $provider, callable $request): array;
}
