<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Cart\CartService;
use App\Domain\Orders\CheckoutService;
use App\Domain\Orders\InvoiceService;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Payments\PaymentService;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Quotation;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Settings;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function __construct(private CheckoutService $checkout, private OrderWorkflow $workflow, private PaymentService $payments) {}

    private function rules(): array
    {
        return ['idempotency_key' => 'required|string|min:16|max:80', 'fulfilment' => 'required|in:delivery,pickup', 'payment_method' => 'required|in:razorpay,cod,credit,bank_transfer', ...self::addressRules('shipping_address', request('fulfilment') === 'delivery'), ...self::addressRules('billing_address', false),
            'gstin' => ['nullable', self::gstinRule()], 'business_name' => 'nullable|required_with:gstin|string|max:160', 'customer_note' => 'nullable|string|max:1000', 'delivery_instructions' => 'nullable|string|max:500'];
    }

    public function store(Request $r, CartService $carts)
    {
        $d = $r->validate($this->rules() + ['customer_name' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190', 'phone' => ['required', 'regex:/^(\+?91)?[6-9]\d{9}$/'], 'expected_total' => ['required', ...self::dec()], 'save_address' => 'boolean']);
        if ($d['fulfilment'] === 'pickup' && ! Settings::get('pickup_enabled')) {
            throw new BusinessException('Store pickup is not available.', 'fulfilment');
        }
        if ($done = Order::where('idempotency_key', $d['idempotency_key'])->first()) {
            return $this->placed($done);
        }
        $cart = $carts->current() ?? throw new BusinessException('Your cart is empty.', 'empty_cart');
        $o = $this->checkout->place($cart, $r->user(), array_filter($d, fn ($v) => $v !== null));
        if ($r->user() && ($d['save_address'] ?? false) && $o->shipping_address) {
            $r->user()->addresses()->firstOrCreate($o->shipping_address);
        }

        return $this->placed($o);
    }

    public function acceptQuote(Request $r, string $token)
    {
        $q = Quotation::where('access_token', $token)->firstOrFail();
        $d = $r->validate($this->rules());

        return $this->placed($this->checkout->fromQuotation($q, array_filter($d, fn ($v) => $v !== null)));
    }

    private function placed(Order $o) { return response()->json(['token' => $o->access_token, 'number' => $o->number, 'status' => $o->status, 'needs_payment' => $o->status === 'payment_processing'], 201); }

    /** The long random token in the link is the key, so guests can follow their order without an account. */
    private function byToken(string $token): Order { return Order::where('access_token', $token)->firstOrFail(); }

    public function show(string $token)
    {
        $o = $this->byToken($token)->load('items.variant.product.images', 'items.variant.product.category', 'history', 'payments', 'refunds', 'shipments.items', 'returns', 'invoice');

        return ['order' => self::present($o)];
    }

    public static function present(Order $o): array
    {
        $delivered = $o->history->where('to_status', 'delivered')->max('created_at');

        return $o->only('number', 'status', 'payment_method', 'payment_status', 'fulfilment', 'customer_type', 'customer_name', 'email', 'phone', 'shipping_address', 'billing_address', 'gstin', 'business_name', 'subtotal', 'coupon_code', 'coupon_discount', 'delivery_charge', 'tax_total', 'grand_total', 'paid_total', 'refunded_total', 'customer_note', 'delivery_instructions') + [
            'token' => $o->access_token, 'placed_at' => $o->created_at->toIso8601String(), 'pay_before' => $o->status === 'payment_processing' ? $o->payment_expires_at?->toIso8601String() : null, 'credit_due_on' => $o->credit_due_on?->toDateString(),
            'bank_details' => $o->payment_method === 'bank_transfer' && $o->payment_status === 'unpaid' ? Settings::get('bank_details') : null,
            'items' => $o->items->map(fn ($i) => ['id' => $i->id, 'name' => $i->product_name, 'label' => $i->variant_label, 'sku' => $i->sku, 'brand' => $i->brand_name, 'unit' => $i->unit, 'quantity' => Num::plain($i->quantity), 'price' => $i->unit_price, 'discount' => $i->discount, 'total' => $i->line_total,
                'gst_rate' => Num::plain($i->gst_rate), 'slug' => $i->variant?->product?->slug, 'art' => ['material' => $i->variant?->product?->category?->material ?? 'ply', 'swatch' => $i->variant?->product?->swatch, 'seed' => $i->variant?->product_id ?? $i->id, 'shape' => $i->variant?->product?->category?->slug], 'image' => $i->variant?->product?->images->first()?->url,
                'shipped' => Num::plain($i->shipped_quantity), 'returnable' => Num::plain(Num::qty(Num::milli($i->shipped_quantity) - Num::milli($i->returned_quantity))), 'factor' => Num::plain($i->unit_factor)])->all(),
            'history' => $o->history->map(fn ($h) => ['status' => $h->to_status, 'note' => $h->note, 'at' => $h->created_at->toIso8601String()])->all(),
            'shipments' => $o->shipments->map(fn ($s) => $s->only('number', 'carrier', 'tracking_number', 'vehicle_number', 'driver_phone') + ['dispatched_at' => $s->dispatched_at->toIso8601String()])->all(),
            'payments' => $o->payments->where('status', 'captured')->values()->map(fn ($p) => ['amount' => $p->amount, 'provider' => $p->provider, 'method' => $p->method, 'at' => $p->captured_at?->toIso8601String()])->all(),
            'refunds' => $o->refunds->map(fn ($f) => ['amount' => $f->amount, 'status' => $f->status, 'at' => $f->created_at->toIso8601String()])->all(),
            'returns' => $o->returns->map(fn ($x) => ['number' => $x->number, 'item_id' => $x->order_item_id, 'quantity' => Num::plain($x->quantity), 'status' => $x->status, 'reason' => $x->reason, 'note' => $x->staff_note])->all(),
            'can_cancel' => in_array($o->status, ['pending', 'payment_processing', 'confirmed'], true) && $o->shipments->isEmpty(), 'can_return' => $delivered && now()->subDays((int) Settings::get('return_window_days'))->lte($delivered),
            'invoice_ready' => ! in_array($o->status, ['pending', 'payment_processing', 'cancelled'], true) && ($o->invoice || ! array_intersect(Settings::missing(), ['legal_name', 'gstin', 'state'])),
        ];
    }

    public function pay(string $token) { return $this->payments->start($this->byToken($token)); }

    public function verifyPayment(Request $r, string $token)
    {
        $d = $r->validate(['razorpay_order_id' => 'required|string|max:80', 'razorpay_payment_id' => 'required|string|max:80', 'razorpay_signature' => 'required|string|max:200']);

        return ['status' => $this->payments->verify($this->byToken($token), $d['razorpay_order_id'], $d['razorpay_payment_id'], $d['razorpay_signature'])->status];
    }

    public function webhook(Request $r)
    {
        $this->payments->webhook($r->getContent(), (string) $r->header('X-Razorpay-Signature'), (string) $r->header('X-Razorpay-Event-Id'));

        return ['ok' => true];
    }

    public function cancel(Request $r, string $token)
    {
        $this->workflow->cancel($this->byToken($token), $r->validate(['reason' => 'nullable|string|max:200'])['reason'] ?? 'Cancelled by customer', true);

        return $this->show($token);
    }

    public function requestReturn(Request $r, string $token)
    {
        $d = $r->validate(['item_id' => 'required|integer', 'quantity' => ['required', ...self::dec(3, true)], 'reason' => 'required|in:damaged,wrong_item,quality,not_needed,other', 'details' => 'nullable|string|max:1000']);
        $this->workflow->requestReturn($this->byToken($token)->items()->findOrFail($d['item_id']), Num::milli($d['quantity']), $d['reason'], $d['details'] ?? null);

        return $this->show($token);
    }

    public function invoice(string $token, InvoiceService $inv)
    {
        $o = $this->byToken($token);
        $i = $inv->issue($o);

        return response($inv->pdf('pdf.invoice', ['o' => $o->load('items'), 'inv' => $i]), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.str_replace('/', '-', $i->number).'.pdf"']);
    }

    /** Guest lookup needs both the order number and the phone it was placed with. */
    public function track(Request $r)
    {
        $d = $r->validate(['number' => 'required|string|max:40', 'phone' => 'required|string|max:20']);
        $o = Order::where('number', strtoupper(trim($d['number'])))->first();
        $tail = fn ($p) => substr(preg_replace('/\D/', '', $p), -10);
        if (! $o || strlen($tail($d['phone'])) !== 10 || $tail($o->phone) !== $tail($d['phone'])) {
            throw new BusinessException('We could not find an order with that number and phone.', 'not_found', 404);
        }

        return ['token' => $o->access_token];
    }
}
