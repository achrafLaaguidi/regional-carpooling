<?php

declare(strict_types=1);

namespace App\Entity;

use App\Domain\Time;
use App\Enum\PaymentStatus;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment')]
#[ORM\UniqueConstraint(name: 'uniq_payment_reference', columns: ['simulated_reference'])]
class Payment
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true)]
    private Booking $booking;

    #[ORM\Column]
    private int $amountCents;

    #[ORM\Column]
    private int $refundedAmountCents = 0;

    #[ORM\Column(length: 24, enumType: PaymentStatus::class)]
    private PaymentStatus $status = PaymentStatus::PENDING;

    #[ORM\Column(length: 32)]
    private string $simulatedReference;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $paidAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $refundedAt = null;

    #[ORM\Column]
    private DateTimeImmutable $createdAt;

    public function __construct(Booking $booking, string $simulatedReference, DateTimeImmutable $createdAt)
    {
        $createdAt = Time::utc($createdAt);
        if (!preg_match('/^[A-Z0-9-]{4,32}\z/', $simulatedReference) || $createdAt < $booking->getCreatedAt()) {
            throw new \InvalidArgumentException('Invalid simulated payment reference or timestamp.');
        }

        $this->booking = $booking;
        $this->simulatedReference = $simulatedReference;
        $this->amountCents = $booking->getTotalPriceCents();
        $this->createdAt = $createdAt;
    }

    public function markPaid(DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        if ($this->status !== PaymentStatus::PENDING || $at < $this->createdAt) {
            throw new \DomainException('Payment cannot be marked paid.');
        }
        $this->paidAt = $at;
        $this->status = PaymentStatus::PAID;
    }

    public function markFailed(): void
    {
        if ($this->status !== PaymentStatus::PENDING) {
            throw new \DomainException('Only a pending payment can fail.');
        }
        $this->status = PaymentStatus::FAILED;
    }

    public function refundTo(int $refundedTotalCents, DateTimeImmutable $at): void
    {
        $at = Time::utc($at);
        if (!in_array($this->status, [PaymentStatus::PAID, PaymentStatus::PARTIALLY_REFUNDED], true)
            || $this->booking->getCancelledAt() === null || $at < $this->booking->getCancelledAt()
            || $this->paidAt === null || $at < ($this->refundedAt ?? $this->paidAt)
            || $refundedTotalCents <= $this->refundedAmountCents || $refundedTotalCents > $this->amountCents
            || ($this->status === PaymentStatus::PARTIALLY_REFUNDED && $refundedTotalCents !== $this->amountCents)
        ) {
            throw new \DomainException('Invalid simulated refund.');
        }
        $this->refundedAmountCents = $refundedTotalCents;
        $this->refundedAt = $at;
        $this->status = $refundedTotalCents === $this->amountCents
            ? PaymentStatus::REFUNDED
            : PaymentStatus::PARTIALLY_REFUNDED;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBooking(): Booking
    {
        return $this->booking;
    }

    public function getAmountCents(): int
    {
        return $this->amountCents;
    }

    public function getRefundedAmountCents(): int
    {
        return $this->refundedAmountCents;
    }

    public function getStatus(): PaymentStatus
    {
        return $this->status;
    }

    public function getSimulatedReference(): string
    {
        return $this->simulatedReference;
    }

    public function getPaidAt(): ?DateTimeImmutable
    {
        return $this->paidAt;
    }

    public function getRefundedAt(): ?DateTimeImmutable
    {
        return $this->refundedAt;
    }

    public function getCreatedAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
