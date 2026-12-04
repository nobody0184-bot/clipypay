<?php

namespace App\Services\Blockchain;

use Brick\Math\BigInteger;
use InvalidArgumentException;

class TokenAmountFormatter
{
    public function format(string $amountRaw, int $decimals): string
    {
        if (! preg_match('/^0x[a-fA-F0-9]{64}$/', $amountRaw)) {
            throw new InvalidArgumentException('Token amount must be a 32-byte hexadecimal value.');
        }

        return $this->formatAtomic(
            BigInteger::fromBase(substr($amountRaw, 2), 16)->toBase(10),
            $decimals,
        );
    }

    public function formatAtomic(string $amountAtomic, int $decimals): string
    {
        if (! preg_match('/^-?[0-9]{1,78}$/', $amountAtomic)) {
            throw new InvalidArgumentException('Atomic token amount must be a decimal integer string.');
        }

        if ($decimals < 0 || $decimals > 36) {
            throw new InvalidArgumentException('Token decimals must be between 0 and 36.');
        }

        $negative = str_starts_with($amountAtomic, '-');
        $units = BigInteger::of($negative ? substr($amountAtomic, 1) : $amountAtomic);

        if ($decimals === 0) {
            return ($negative ? '-' : '').$units->toBase(10);
        }

        $scale = BigInteger::of(10)->power($decimals);
        $whole = $units->quotient($scale)->toBase(10);
        $fraction = str_pad($units->mod($scale)->toBase(10), $decimals, '0', STR_PAD_LEFT);
        $fraction = rtrim($fraction, '0');
        $formatted = $fraction === '' ? $whole : $whole.'.'.$fraction;

        return ($negative ? '-' : '').$formatted;
    }
}
