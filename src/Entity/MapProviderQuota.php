<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Shared provider cooldown; maintained atomically by DBAL. */
#[ORM\Entity]
#[ORM\Table(name: 'map_provider_quota')]
class MapProviderQuota
{
    #[ORM\Id]
    #[ORM\Column(length: 16)]
    private string $provider;

    #[ORM\Column(type: 'bigint')]
    private int $nextRequestUs;
}
