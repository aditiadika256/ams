<?php

namespace App\Support;

class Money
{
    public static function normalize(string $amount): string
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');

        return (ltrim($whole, '0') ?: '0').'.'.substr(str_pad($fraction, 2, '0'), 0, 2);
    }
}
