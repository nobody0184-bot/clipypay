<?php

namespace App\Services\Payments;

use RuntimeException;

class PaymentRequestIdempotencyException extends RuntimeException
{
}
