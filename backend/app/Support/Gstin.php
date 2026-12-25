<?php

namespace App\Support;

final class Gstin
{
    public const STATES = ['01' => 'Jammu and Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh', '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan', '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh', '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura', '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand', '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat', '26' => 'Dadra and Nagar Haveli and Daman and Diu', '27' => 'Maharashtra', '29' => 'Karnataka', '30' => 'Goa', '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry', '35' => 'Andaman and Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh'];

    /** Checks shape, state code and the check character. It cannot tell whether the number is active; staff confirm that on the GST portal. */
    public static function valid(?string $g): bool
    {
        $g = strtoupper((string) $g);
        if (! preg_match('/^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $g) || ! isset(self::STATES[substr($g, 0, 2)])) {
            return false;
        }

        return self::checkChar(substr($g, 0, 14)) === $g[14];
    }

    public static function checkChar(string $first14): string
    {
        $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $sum = 0;
        for ($i = 0; $i < 14; $i++) {
            $p = strpos($chars, $first14[$i]) * ($i % 2 ? 2 : 1);
            $sum += intdiv($p, 36) + $p % 36;
        }

        return $chars[(36 - $sum % 36) % 36];
    }

    public static function state(string $g): ?string { return self::STATES[substr($g, 0, 2)] ?? null; }
}
