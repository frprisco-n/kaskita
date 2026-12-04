<?php

namespace App\Support;

use InvalidArgumentException;

final class RupiahFormatter
{
    public static function format(string|int $amount): string
    {
        $normalized = trim((string) $amount);

        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,2}))?$/', $normalized, $matches)) {
            throw new InvalidArgumentException("Invalid Rupiah amount: [{$amount}].");
        }

        $isNegative = $matches[1] === '-';
        $integerPart = ltrim($matches[2], '0');
        $integerPart = $integerPart === '' ? '0' : $integerPart;
        $fractionPart = str_pad($matches[3] ?? '', 2, '0');

        if ($integerPart === '0' && $fractionPart === '00') {
            $isNegative = false;
        }

        $formattedInteger = (string) preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $integerPart);
        $prefix = $isNegative ? '-Rp ' : 'Rp ';

        if ($fractionPart === '00') {
            return $prefix.$formattedInteger;
        }

        return $prefix.$formattedInteger.','.$fractionPart;
    }
}
