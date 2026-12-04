<?php

namespace App\Services\Payments;

use RuntimeException;
use Throwable;

class PaymentRequestAddressException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $reason,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
