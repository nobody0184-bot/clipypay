<?php

namespace App\Services\Blockchain;

final class RpcQuantity
{
    public static function assert(mixed $value, string $field): string
    {
        if (! is_string($value) || ! preg_match('/^0x(?:0|[1-9a-fA-F][0-9a-fA-F]*)$/', $value)) {
            throw new BscRpcException("BSC RPC returned an invalid quantity for {$field}.");
        }

        return $value;
    }

    public static function toInt(mixed $value, string $field): int
    {
        $quantity = hexdec(substr(self::assert($value, $field), 2));

        if (! is_int($quantity)) {
            throw new BscRpcException("BSC RPC quantity for {$field} exceeds the supported integer range.");
        }

        return $quantity;
    }
}
