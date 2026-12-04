<?php

namespace App\Services\Wallets;

final class WalletSignerReference
{
    public static function isValid(string $reference): bool
    {
        return (bool) preg_match('#^(?:kms|vault|hsm):[A-Za-z0-9][A-Za-z0-9._:/-]{0,250}$#D', $reference);
    }
}
