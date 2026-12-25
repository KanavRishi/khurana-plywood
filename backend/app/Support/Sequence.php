<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class Sequence
{
    /** Gap-free when called inside the transaction that uses the number. */
    public static function next(string $name): int
    {
        return (int) DB::selectOne('INSERT INTO sequences (name, value) VALUES (?, 1) ON CONFLICT (name) DO UPDATE SET value = sequences.value + 1 RETURNING value', [$name])->value;
    }

    public static function monthly(string $prefix): string
    {
        $m = now()->format('ym');

        return sprintf('%s-%s-%04d', $prefix, $m, self::next("$prefix-$m"));
    }

    /** GST invoice numbers restart each financial year (April to March) and may not exceed 16 characters. */
    public static function invoice(): string
    {
        $y = now()->month >= 4 ? now()->year : now()->year - 1;
        $fy = sprintf('%02d-%02d', $y % 100, ($y + 1) % 100);

        return sprintf('KP/%s/%05d', $fy, self::next("invoice-$fy"));
    }
}
