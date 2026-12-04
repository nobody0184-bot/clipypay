<?php

namespace App\Services\Blockchain;

use RuntimeException;
use Throwable;

class BscRpcException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $rpcCode = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
