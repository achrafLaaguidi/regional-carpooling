<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Mapping of the ADR-025 ledger; writes are owned by TripTransaction through DBAL. */
#[ORM\Entity]
#[ORM\Table(name: 'booking_request')]
class BookingRequest
{
    #[ORM\Id]
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false)]
    private User $passenger;

    #[ORM\Id]
    #[ORM\Column(length: 36)]
    private string $operationId;

    #[ORM\Column(length: 64)]
    private string $fingerprint;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: true, unique: true)]
    private ?Booking $booking = null;
}
