<?php

declare(strict_types=1);

namespace App\Enum;

enum BusinessError: string
{
    case NOT_FOUND = 'not_found';
    case ACCESS_DENIED = 'access_denied';
    case INVALID_PORTION = 'invalid_portion';
    case INVALID_PRICE = 'invalid_price';
    case INSUFFICIENT_SEATS = 'insufficient_seats';
    case BOOKING_NOT_ALLOWED = 'booking_not_allowed';
    case PAYMENT_DECLINED = 'payment_declined';
    case CANCELLATION_NOT_ALLOWED = 'cancellation_not_allowed';
    case INVALID_TRIP_TRANSITION = 'invalid_trip_transition';
    case REVIEW_NOT_ALLOWED = 'review_not_allowed';
    case DUPLICATE_REVIEW = 'duplicate_review';
    case INVALID_OPERATION_ID = 'invalid_operation_id';
    case IDEMPOTENCY_CONFLICT = 'idempotency_conflict';
    case TEMPORARY_CONFLICT = 'temporary_conflict';
}
