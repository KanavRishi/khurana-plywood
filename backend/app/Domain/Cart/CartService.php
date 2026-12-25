<?php

namespace App\Domain\Cart;

use App\Domain\Pricing\CouponService;
use App\Domain\Pricing\PricingService;
use App\Models\Cart;
use App\Models\DeliveryZone;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Settings;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CartService
{
    public const COOKIE = 'kp_cart';

    public const WITH = ['variant.product.category', 'variant.product.brand', 'variant.product.images', 'variant.units', 'variant.stock', 'variant.attributeValues.attribute'];

    /** Units a customer may buy part of. Everything else is sold whole. */
    private const DIVISIBLE = ['kg', 'sqft', 'sqm'];

    public function __construct(private PricingService $pricing, private CouponService $coupons) {}

    /**
     * The signed-in customer's cart, or the browser's guest cart.
     * The guest token has its own encrypted cookie, not a session entry: two overlapping requests each save
     * the whole session, so the slower one could wipe a token the faster one had just stored.
     */
    public function current(bool $create = false): ?Cart
    {
        $user = auth()->user();
        $cart = $user ? Cart::where('user_id', $user->id)->first() : $this->guestCart();
        if (! $cart && $create) {
            $cart = $user ? Cart::firstOrCreate(['user_id' => $user->id], ['token' => (string) Str::uuid()]) : Cart::create(['token' => (string) Str::uuid()]);
            if (! $user) {
                Cookie::queue(self::COOKIE, $cart->token, 60 * 24 * 30);
                request()->cookies->set(self::COOKIE, $cart->token); // so the rest of this request sees it
            }
        }

        return $cart;
    }

    private function guestCart(): ?Cart
    {
        $token = request()->cookie(self::COOKIE);

        return is_string($token) && Str::isUuid($token) ? Cart::where('token', $token)->whereNull('user_id')->first() : null;
    }

    /** Moves a guest cart into the account at sign-in. */
    public function mergeGuest(User $user): void
    {
        $guest = $this->guestCart()?->load('items');
        if (! $guest) {
            return;
        }
        DB::transaction(function () use ($guest, $user) {
            $mine = Cart::firstOrCreate(['user_id' => $user->id], ['token' => (string) Str::uuid()]);
            foreach ($guest->items as $i) {
                $row = $mine->items()->firstOrNew(['variant_id' => $i->variant_id, 'unit' => $i->unit]);
                $row->fill(['quantity' => Num::qty(max(Num::milli($row->quantity), Num::milli($i->quantity))), 'saved_for_later' => $i->saved_for_later])->save();
            }
            $mine->coupon_code ??= $guest->coupon_code;
            $mine->save();
            $guest->delete();
        });
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    /** How many of this unit the free stock can fill. */
    private function left(ProductVariant $v, string $unit, int $factor): string
    {
        $n = intdiv(max(0, $v->availableMilli()) * 1000, $factor);

        return Num::plain(Num::qty(in_array($unit, self::DIVISIBLE, true) ? $n : $n - $n % 1000));
    }

    public function assertBuyable(ProductVariant $v, string $unit, int $qty): void
    {
        $p = $v->product;
        if (! $v->is_active || $v->trashed() || ! \App\Models\Product::live()->whereKey($p->id)->exists()) {
            throw new BusinessException('This item is no longer available.', 'unavailable');
        }
        if ($qty <= 0 || (! in_array($unit, self::DIVISIBLE, true) && $qty % 1000 !== 0)) {
            throw new BusinessException('Enter a whole quantity of at least 1.', 'quantity');
        }
        $price = $this->pricing->price($v, auth()->user(), $qty, $unit);
        if ($price['base_qty'] > $v->availableMilli()) {
            $left = $this->left($v, $unit, $price['factor']);
            throw new BusinessException($v->availableMilli() > 0 ? "Only $left available right now." : 'This item is out of stock.', 'out_of_stock', 422, ['available' => $left]);
        }
    }

    /**
     * Everything the cart and checkout pages show, worked out on the server.
     * Money in the result is whole paise; presenters turn it into decimals.
     */
    public function summary(?Cart $cart, ?User $user, ?string $pincode = null, string $fulfilment = 'delivery', ?string $email = null, bool $lock = false): array
    {
        $items = $cart ? $cart->items()->with(self::WITH)->get() : collect();
        $lines = [];
        $saved = [];
        $issues = [];
        $live = \App\Models\Product::live()->whereIn('products.id', $items->map(fn ($i) => $i->variant?->product_id)->filter()->unique())->pluck('id')->flip();
        foreach ($items as $i) {
            $v = $i->variant;
            if (! $v || ! $v->is_active || ! isset($live[$v->product_id])) {
                $issues[] = ['item_id' => $i->id, 'code' => 'unavailable', 'message' => ($v?->product->name ?? 'An item').' is no longer available.'];
                $saved[] = ['item' => $i, 'variant' => $v, 'unavailable' => true];

                continue;
            }
            $qty = Num::milli($i->quantity);
            $p = $this->pricing->price($v, $user, $qty, $i->unit);
            $line = ['item' => $i, 'variant' => $v, 'qty' => $qty, 'total' => Num::mulDiv($p['price'], $qty, 1000), 'mrp_total' => Num::mulDiv($p['mrp'], $qty, 1000)] + $p;
            if ($i->saved_for_later) {
                $saved[] = $line;

                continue;
            }
            $lines[] = $line;
        }
        // The same variant may sit in the cart under two units, so stock is checked per variant.
        $wanted = [];
        foreach ($lines as $l) {
            $wanted[$l['variant']->id] = ($wanted[$l['variant']->id] ?? 0) + $l['base_qty'];
        }
        foreach ($lines as $l) {
            if ($wanted[$l['variant']->id] > ($free = $l['variant']->availableMilli())) {
                $left = $this->left($l['variant'], $l['unit'], $l['factor']);
                $issues[] = ['item_id' => $l['item']->id, 'code' => 'out_of_stock', 'message' => "{$l['variant']->product->name} {$l['variant']->label}: only $left left.", 'available' => $left];
            }
        }

        $subtotal = array_sum(array_column($lines, 'total'));
        $discounts = array_fill(0, count($lines), 0);
        $coupon = null;
        $couponError = null;
        if ($cart?->coupon_code && $lines) {
            try {
                [$coupon, $discounts] = $this->coupons->apply($cart->coupon_code, $lines, $user, $email, $lock);
            } catch (BusinessException $e) {
                $couponError = $e->getMessage();
            }
        }
        $off = array_sum($discounts);
        $delivery = $this->delivery($subtotal - $off, $pincode, $fulfilment);
        $tax = 0;
        foreach ($lines as $k => $l) {
            $lines[$k]['discount'] = $discounts[$k];
            $lines[$k]['net'] = $l['total'] - $discounts[$k];
            $lines[$k]['discount_label'] = $l['discount'] ?? null;
            [$lines[$k]['taxable'], $lines[$k]['tax']] = Num::splitTax($lines[$k]['net'], $l['variant']->product->gst_rate);
            $tax += $lines[$k]['tax'];
        }
        $tax += Num::splitTax($delivery['charge'] ?? 0, Settings::get('delivery_gst_rate'))[1];

        return ['lines' => $lines, 'saved' => $saved, 'issues' => $issues, 'subtotal' => $subtotal, 'mrp_total' => array_sum(array_column($lines, 'mrp_total')), 'coupon' => $coupon, 'coupon_error' => $couponError,
            'coupon_discount' => $off, 'delivery' => $delivery, 'tax' => $tax, 'total' => $subtotal - $off + ($delivery['charge'] ?? 0)];
    }

    /** charge is null until a pincode is known, or when the area is not served. */
    public function delivery(int $goodsValue, ?string $pincode, string $fulfilment): array
    {
        if ($fulfilment === 'pickup') {
            return ['charge' => 0, 'serviceable' => true, 'pickup' => true, 'cod_allowed' => true];
        }
        if (! $pincode) {
            return ['charge' => null, 'serviceable' => null];
        }
        $z = DeliveryZone::where('is_active', true)->whereRaw("? LIKE pincode_prefix || '%'", [$pincode])->orderByRaw('length(pincode_prefix) DESC')->first();
        if (! $z) {
            return ['charge' => null, 'serviceable' => false];
        }
        $free = $z->free_above !== null && $goodsValue >= Num::paise($z->free_above);

        return ['charge' => $free ? 0 : Num::paise($z->charge), 'serviceable' => true, 'days' => [$z->days_min, $z->days_max], 'free_above' => $z->free_above, 'cod_allowed' => $z->cod_allowed, 'zone' => $z->name];
    }
}
