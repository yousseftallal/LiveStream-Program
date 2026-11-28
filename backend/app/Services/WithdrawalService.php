<?php

namespace App\Services;

use InvalidArgumentException;

class WithdrawalService
{
    /** @return array{amount:string,exchange_rate:string} */
    public function quote(int $coinAmount, string $fiatPerCoin): array
    {
        if ($coinAmount < 1 || $coinAmount > 1_000_000_000) {
            throw new InvalidArgumentException('Coin amount must be between 1 and 1,000,000,000.');
        }

        $fiatPerCoin = trim($fiatPerCoin);

        if (preg_match('/^(\d{1,6})(?:\.(\d{1,8}))?$/', $fiatPerCoin, $matches) !== 1) {
            throw new InvalidArgumentException('The configured withdrawal exchange rate is invalid.');
        }

        $fraction = str_pad($matches[2] ?? '', 8, '0');
        $rateScaled = ((int) $matches[1] * 100_000_000) + (int) $fraction;

        if ($rateScaled < 1) {
            throw new InvalidArgumentException('The configured withdrawal exchange rate must be greater than zero.');
        }

        // Convert to cents using integer arithmetic: fiat/coin has 8 decimal places.
        $centsPerCoin = intdiv($rateScaled, 1_000_000);
        $remainingRate = $rateScaled % 1_000_000;
        $baseCents = $coinAmount * $centsPerCoin;
        $fractionalCents = intdiv(($coinAmount * $remainingRate) + 500_000, 1_000_000);

        if ($baseCents > PHP_INT_MAX - $fractionalCents) {
            throw new InvalidArgumentException('The configured withdrawal quote exceeds the supported amount.');
        }

        $totalCents = $baseCents + $fractionalCents;
        $formattedRate = $matches[1].'.'.$fraction;

        return [
            'amount' => intdiv($totalCents, 100).'.'.str_pad((string) ($totalCents % 100), 2, '0', STR_PAD_LEFT),
            'exchange_rate' => $formattedRate,
        ];
    }
}
