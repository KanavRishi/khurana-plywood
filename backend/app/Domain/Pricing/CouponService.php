<?php

namespace App\Domain\Pricing;

use App\Domain\Catalogue\CategoryTree;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Support\BusinessException;
use App\Support\Num;

class CouponService
{
    public function __construct(private CategoryTree $tree) {}

    /**
     * @param array $lines each with total (paise), variant (ProductVariant) and source
     * @return array{0:Coupon,1:int[]} the coupon and the discount for each line, in paise
     */
    public function apply(string $code, array $lines, ?User $user, ?string $email = null, bool $lock = false): array
    {
        $c = Coupon::whereRaw('upper(code) = ?', [strtoupper(trim($code))])->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $fail = fn (string $why) => throw new BusinessException($why, 'coupon');
        if (! $c || ! $c->is_active || ($c->user_id && $c->user_id !== $user?->id)) {
            $fail('This coupon code is not valid.');
        }
        if ($c->starts_at?->isFuture()) {
            $fail('This coupon is not active yet.');
        }
        if ($c->ends_at?->isPast()) {
            $fail('This coupon has expired.');
        }
        $type = $user?->isWholesale() ? 'wholesale' : 'retail';
        if ($c->audience !== 'all' && $c->audience !== $type) {
            $fail('This coupon does not apply to your account.');
        }
        $subtotal = array_sum(array_column($lines, 'total'));
        if ($subtotal < Num::paise($c->min_cart_value)) {
            $fail('Add items worth ₹'.Num::plain($c->min_cart_value).' or more to use this coupon.');
        }
        $used = Order::where('coupon_id', $c->id)->where('status', '!=', 'cancelled');
        if ($c->usage_limit && (clone $used)->count() >= $c->usage_limit) {
            $fail('This coupon has been fully used.');
        }
        if ($c->per_customer_limit && ($user || $email)) {
            $mine = (clone $used)->where(fn ($q) => $q->when($user, fn ($w) => $w->where('user_id', $user->id))->when($email, fn ($w) => $w->orWhereRaw('lower(email) = ?', [strtolower($email)])));
            if ($mine->count() >= $c->per_customer_limit) {
                $fail('You have already used this coupon.');
            }
        }

        $eligible = array_filter($lines, fn ($l) => $c->product_id ? $l['variant']->product_id === $c->product_id
            : (! $c->category_id || in_array($c->category_id, $this->tree->ancestors($l['variant']->product->category_id), true)));
        $base = array_sum(array_column($eligible, 'total'));
        if ($base === 0) {
            $fail('This coupon does not apply to the items in your cart.');
        }
        $off = $c->type === 'percent' ? Num::percent($base, $c->value) : Num::paise($c->value);
        if ($c->max_discount !== null) {
            $off = min($off, Num::paise($c->max_discount));
        }
        $off = min($off, $base);

        // Share the discount across lines in proportion, so each line's GST is right; the last line takes the rounding.
        $out = array_fill_keys(array_keys($lines), 0);
        $left = $off;
        $last = array_key_last($eligible);
        foreach ($eligible as $k => $l) {
            $out[$k] = $k === $last ? $left : min($left, intdiv($off * $l['total'], $base));
            $left -= $out[$k];
        }

        return [$c, $out];
    }
}
