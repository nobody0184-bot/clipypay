<?php

namespace App\Services\Blockchain;

use InvalidArgumentException;

final class BscAddress
{
    public static function isValid(string $address): bool
    {
        return (bool) preg_match('/^0x[a-fA-F0-9]{40}$/', $address);
    }

    public static function normalize(string $address): string
    {
        if (! self::isValid($address)) {
            throw new InvalidArgumentException('A valid 20-byte BSC address is required.');
        }

        return strtolower($address);
    }
}
