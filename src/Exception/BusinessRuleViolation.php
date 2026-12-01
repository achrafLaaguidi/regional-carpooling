<?php

declare(strict_types=1);

namespace App\Exception;

use App\Enum\BusinessError;

final class BusinessRuleViolation extends \DomainException
{
    public function __construct(public readonly BusinessError $reason, ?\Throwable $previous = null)
    {
        parent::__construct($reason->value, 0, $previous);
    }
}
