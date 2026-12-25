<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Business settings the owner edits in the admin panel. */
class Settings
{
    public const DEFAULTS = [
        'store_name' => 'Khurana Plywood', 'legal_name' => null, 'address' => 'Lakar Mandi, India', 'city' => null, 'state' => null, 'pincode' => null,
        'phone' => null, 'email' => null, 'whatsapp' => null, 'gstin' => null, 'opening_hours' => null, 'map_url' => null,
        'cod_enabled' => true, 'cod_limit' => '25000.00', 'bank_transfer_enabled' => true, 'bank_details' => null, 'pickup_enabled' => true,
        'online_hold_minutes' => 30, 'delivery_gst_rate' => '18', 'return_window_days' => 7, 'announcement' => null, 'announcement_hi' => null, 'announcement_pa' => null,
    ];

    public const PUBLIC = ['store_name', 'address', 'city', 'state', 'pincode', 'phone', 'email', 'whatsapp', 'gstin', 'opening_hours', 'map_url', 'cod_enabled', 'cod_limit', 'bank_transfer_enabled', 'pickup_enabled', 'return_window_days', 'announcement', 'announcement_hi', 'announcement_pa'];

    public static function all(): array
    {
        $saved = Cache::remember('settings', 3600, fn () => DB::table('settings')->pluck('value', 'key')->map(fn ($v) => json_decode($v, true))->all());

        return array_merge(self::DEFAULTS, array_intersect_key($saved, self::DEFAULTS));
    }

    public static function get(string $key): mixed { return self::all()[$key] ?? null; }

    public static function put(array $values): void
    {
        $before = array_intersect_key(self::all(), $values);
        foreach (array_intersect_key($values, self::DEFAULTS) as $k => $v) {
            DB::table('settings')->updateOrInsert(['key' => $k], ['value' => json_encode($v), 'updated_at' => now()]);
        }
        Cache::forget('settings');
        AuditLog::create(['user_id' => auth()->id(), 'action' => 'settings.updated', 'before' => $before, 'after' => $values, 'ip' => request()->ip(), 'created_at' => now()]);
    }

    /** What the owner still has to fill in before tax invoices can be issued. */
    public static function missing(): array
    {
        return array_values(array_filter(['legal_name', 'state', 'gstin', 'phone', 'pincode'], fn ($k) => blank(self::get($k))));
    }
}
