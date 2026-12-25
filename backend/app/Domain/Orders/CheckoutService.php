<?php

namespace App\Domain\Orders;

use App\Domain\Cart\CartService;
use App\Domain\Inventory\InventoryService;
use App\Models\BusinessProfile;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Quotation;
use App\Models\User;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Sequence;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CheckoutService
{
    public function __construct(private CartService $carts, private InventoryService $inventory, private OrderWorkflow $workflow) {}

    /** Turns a cart into an order. Prices, stock, coupon and credit are all checked again here, inside one transaction. */
    public function place(Cart $cart, ?User $user, array $d): Order
    {
        $order = DB::transaction(function () use ($cart, $user, $d) {
            $cart = Cart::lockForUpdate()->findOrFail($cart->id); // a double click waits here
            if ($done = Order::where('idempotency_key', $d['idempotency_key'])->first()) {
                return $done;
            }
            $address = $d['shipping_address'] ?? null;
            $s = $this->carts->summary($cart, $user, $address['pincode'] ?? null, $d['fulfilment'], $d['email'], true);
            if (! $s['lines']) {
                throw new BusinessException('Your cart is empty.', 'empty_cart');
            }
            if ($s['issues']) {
                throw new BusinessException($s['issues'][0]['message'], 'cart_changed', 409, ['issues' => $s['issues']]);
            }
            if ($s['coupon_error']) {
                throw new BusinessException($s['coupon_error'], 'coupon', 409);
            }
            if ($s['delivery']['serviceable'] === false) {
                throw new BusinessException('We do not deliver to this pincode yet. Choose store pickup or ask us for a quotation.', 'not_serviceable');
            }
            if (Num::paise($d['expected_total']) !== $s['total']) {
                throw new BusinessException('A price in your cart has changed. Please review the new total.', 'total_changed', 409, ['total' => Num::money($s['total'])]);
            }
            $this->checkMethod($d['payment_method'], $s['total'], $s['delivery'], $user, isset($d['gstin']));

            $order = $this->create($user, $d, [
                'subtotal' => $s['subtotal'], 'coupon_discount' => $s['coupon_discount'], 'coupon_id' => $s['coupon']?->id, 'coupon_code' => $s['coupon']?->code,
                'delivery' => $s['delivery']['charge'], 'tax' => $s['tax'], 'total' => $s['total'],
            ], array_map(fn ($l) => $this->lineFromVariant($l['variant'], $l), $s['lines']));
            $cart->items()->where('saved_for_later', false)->delete();
            $cart->update(['coupon_code' => null, 'reminded_at' => null]);

            return $order;
        });
        if ($order->wasRecentlyCreated) {
            $this->workflow->announce($order);
        }

        return $order;
    }

    public function fromQuotation(Quotation $q, array $d): Order
    {
        $order = DB::transaction(function () use ($q, $d) {
            $q = Quotation::with('items.variant.product.brand', 'items.variant.product.category', 'items.variant.attributeValues.attribute')->lockForUpdate()->findOrFail($q->id);
            if ($q->order_id) {
                return Order::findOrFail($q->order_id);
            }
            if ($q->status !== 'quoted') {
                throw new BusinessException('This quotation is not open for acceptance.');
            }
            if ($q->valid_until?->endOfDay()->isPast()) {
                throw new BusinessException('This quotation has expired. Please ask us for a fresh price.', 'expired');
            }
            $lines = [];
            $sub = $tax = 0;
            foreach ($q->items as $i) {
                $price = Num::paise($i->unit_price);
                $qty = Num::milli($i->quantity);
                $net = Num::mulDiv($price, $qty, 1000);
                [$taxable, $t] = Num::splitTax($net, $i->gst_rate);
                $sub += $net;
                $tax += $t;
                $l = ['unit' => $i->unit, 'factor' => 1000, 'qty' => $qty, 'base_qty' => $qty, 'mrp' => $price, 'price' => $price, 'discount' => 0, 'net' => $net, 'taxable' => $taxable, 'tax' => $t];
                $lines[] = $i->variant ? $this->lineFromVariant($i->variant, $l, $i->gst_rate)
                    : ['product_name' => $i->description, 'variant_label' => $i->dimensions, 'unit' => $i->unit, 'gst_rate' => $i->gst_rate] + $this->money($l);
            }
            $delivery = $d['fulfilment'] === 'pickup' ? 0 : Num::paise($q->delivery_charge);
            $tax += Num::splitTax($delivery, Settings::get('delivery_gst_rate'))[1];
            $total = $sub + $delivery;
            $this->checkMethod($d['payment_method'], $total, ['cod_allowed' => true], $q->user, isset($d['gstin']));
            $order = $this->create($q->user, $d + ['email' => $q->email, 'phone' => $q->phone, 'customer_name' => $q->customer_name],
                ['subtotal' => $sub, 'coupon_discount' => 0, 'coupon_id' => null, 'coupon_code' => null, 'delivery' => $delivery, 'tax' => $tax, 'total' => $total], $lines);
            $q->update(['status' => 'converted', 'order_id' => $order->id]);

            return $order;
        });
        if ($order->wasRecentlyCreated) {
            $this->workflow->announce($order);
        }

        return $order;
    }

    private function checkMethod(string $method, int $total, array $delivery, ?User $user, bool $hasGstin): void
    {
        $no = fn ($m) => throw new BusinessException($m, 'payment_method');
        match ($method) {
            'cod' => match (true) {
                ! Settings::get('cod_enabled') || ! ($delivery['cod_allowed'] ?? true) => $no('Cash on delivery is not available for this order.'),
                Settings::get('cod_limit') !== null && $total > Num::paise(Settings::get('cod_limit')) => $no('Cash on delivery is available up to ₹'.Num::plain(Settings::get('cod_limit')).'.'),
                default => null,
            },
            'bank_transfer' => Settings::get('bank_transfer_enabled') ?: $no('Bank transfer is not available.'),
            'razorpay' => config('shop.razorpay.key_secret') ?: $no('Online payment is not set up yet.'),
            'credit' => $this->checkCredit($user, $total),
        };
    }

    /** Unpaid credit orders count against the limit. The profile row is locked so two orders cannot both use the same headroom. */
    private function checkCredit(?User $user, int $total): void
    {
        $b = $user?->isWholesale() ? BusinessProfile::where('user_id', $user->id)->lockForUpdate()->first() : null;
        if (! $b || Num::paise($b->credit_limit) === 0) {
            throw new BusinessException('Credit is not enabled on your account.', 'payment_method');
        }
        $free = Num::paise($b->credit_limit) - self::outstanding($user->id);
        if ($total > $free) {
            throw new BusinessException('This order is above your available credit of ₹'.Num::money(max(0, $free)).'.', 'credit_limit', 422, ['available_credit' => Num::money(max(0, $free))]);
        }
        if (Order::where('user_id', $user->id)->where('payment_method', 'credit')->whereNotIn('status', ['cancelled'])->whereColumn('paid_total', '<', 'grand_total')->where('credit_due_on', '<', today())->exists()) {
            throw new BusinessException('You have an overdue credit bill. Please clear it before ordering on credit.', 'credit_overdue');
        }
    }

    public static function outstanding(int $userId): int
    {
        return Num::paise((string) (Order::where('user_id', $userId)->where('payment_method', 'credit')->where('status', '!=', 'cancelled')
            ->sum(DB::raw('greatest(grand_total - (paid_total - refunded_total), 0)')) ?: 0));
    }

    private function money(array $l): array
    {
        return ['unit_factor' => Num::qty($l['factor']), 'quantity' => Num::qty($l['qty']), 'base_quantity' => Num::qty($l['base_qty']), 'unit_mrp' => Num::money($l['mrp']), 'unit_price' => Num::money($l['price']),
            'discount' => Num::money($l['discount']), 'line_total' => Num::money($l['net']), 'taxable_value' => Num::money($l['taxable']), 'tax_amount' => Num::money($l['tax'])];
    }

    private function lineFromVariant($v, array $l, ?string $gst = null): array
    {
        $p = $v->product;

        return ['variant_id' => $v->id, 'product_name' => $p->name, 'variant_label' => $v->label, 'sku' => $v->sku, 'brand_name' => $p->brand?->name, 'category_name' => $p->category->name, 'hsn_code' => $p->hsn_code,
            'specs' => $v->attributeValues->map(fn ($a) => ['name' => $a->attribute->name, 'value' => trim($a->value.' '.$a->attribute->unit)])->all(),
            'unit' => $l['unit'], 'gst_rate' => $gst ?? $p->gst_rate, 'unit_cost' => $v->cost_price] + $this->money($l);
    }

    private function create(?User $user, array $d, array $m, array $lines): Order
    {
        $online = $d['payment_method'] === 'razorpay';
        $wholesale = (bool) $user?->isWholesale();
        $ship = $d['fulfilment'] === 'delivery' ? $d['shipping_address'] : null;
        $order = Order::create([
            'number' => Sequence::monthly('KP'), 'access_token' => Str::random(48), 'idempotency_key' => $d['idempotency_key'] ?? null, 'user_id' => $user?->id,
            'customer_type' => $wholesale ? 'wholesale' : 'retail', 'status' => $online ? 'payment_processing' : 'pending', 'payment_method' => $d['payment_method'], 'fulfilment' => $d['fulfilment'],
            'customer_name' => $d['customer_name'], 'email' => $d['email'], 'phone' => $d['phone'], 'shipping_address' => $ship, 'billing_address' => $d['billing_address'] ?? $ship ?? ['name' => $d['customer_name']],
            'gstin' => $d['gstin'] ?? null, 'business_name' => $d['business_name'] ?? null, 'place_of_supply' => $ship['state'] ?? Settings::get('state'),
            'subtotal' => Num::money($m['subtotal']), 'coupon_discount' => Num::money($m['coupon_discount']), 'coupon_id' => $m['coupon_id'], 'coupon_code' => $m['coupon_code'],
            'delivery_charge' => Num::money($m['delivery']), 'tax_total' => Num::money($m['tax']), 'grand_total' => Num::money($m['total']),
            'credit_due_on' => $d['payment_method'] === 'credit' ? today()->addDays($user->business->credit_days) : null, 'locale' => app()->getLocale(),
            'customer_note' => $d['customer_note'] ?? null, 'delivery_instructions' => $d['delivery_instructions'] ?? null,
            'payment_expires_at' => $online ? now()->addMinutes((int) Settings::get('online_hold_minutes')) : null,
        ]);
        foreach ($lines as $l) {
            $order->items()->create($l);
        }
        $order->history()->create(['to_status' => $order->status, 'user_id' => auth()->id(), 'created_at' => now()]);
        $this->inventory->reserve($order);

        return $order;
    }
}
