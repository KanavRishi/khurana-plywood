<?php

namespace App\Support;

/** Exact arithmetic: money as whole paise, quantities as whole thousandths. No floats touch a total. */
final class Num
{
    public static function paise(string|int|float|null $v): int { return self::scale($v, 2); }
    public static function milli(string|int|float|null $v): int { return self::scale($v, 3); }
    public static function money(int $paise): string { return self::unscale($paise, 2); }
    public static function qty(int $milli): string { return self::unscale($milli, 3); }

    /** 10500 -> "10.5", for people to read. */
    public static function plain(string|int $v): string
    {
        $v = (string) $v;

        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    /** Rounded half up. Inputs are non-negative in every caller. */
    public static function mulDiv(int $a, int $b, int $div): int { return intdiv(2 * $a * $b + $div, 2 * $div); }

    public static function percent(int $paise, string|int|float $percent): int { return self::mulDiv($paise, self::scale($percent, 2), 10000); }

    /** Splits a GST-inclusive amount into [taxable value, tax]. */
    public static function splitTax(int $inclusive, string|int|float $rate): array
    {
        $taxable = self::mulDiv($inclusive, 10000, 10000 + self::scale($rate, 2));

        return [$taxable, $inclusive - $taxable];
    }

    private static function scale(string|int|float|null $v, int $places): int
    {
        $s = is_float($v) ? number_format($v, $places + 2, '.', '') : trim((string) ($v ?? '0'));
        if (! preg_match('/^(-?)(\d*)(?:\.(\d*))?$/', $s, $m)) {
            throw new \InvalidArgumentException("Not a number: $s");
        }
        $frac = str_pad($m[3] ?? '', $places + 1, '0');
        $n = (int) (($m[2] === '' ? '0' : $m[2]).substr($frac, 0, $places)) + ($frac[$places] >= '5' ? 1 : 0);

        return $m[1] === '-' ? -$n : $n;
    }

    private static function unscale(int $n, int $places): string
    {
        $s = str_pad((string) abs($n), $places + 1, '0', STR_PAD_LEFT);

        return ($n < 0 ? '-' : '').substr($s, 0, -$places).'.'.substr($s, -$places);
    }
}
