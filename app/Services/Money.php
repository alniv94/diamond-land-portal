<?php

namespace App\Services;

class Money
{
    public static function cents(int|float|string|null $amount): int
    {
        $value = (string) ($amount ?? '0');
        $negative = str_starts_with($value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($value, '-'), 2), 2, '');

        return ((int) $whole * 100 + (int) substr(str_pad($fraction, 2, '0'), 0, 2)) * ($negative ? -1 : 1);
    }

    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').intdiv(abs($cents), 100).'.'.str_pad((string) (abs($cents) % 100), 2, '0', STR_PAD_LEFT);
    }
}
