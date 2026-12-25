<?php

namespace App\Domain\Payments;

use App\Domain\Inventory\InventoryService;
use App\Domain\Orders\OrderWorkflow;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Refund;
use App\Support\BusinessException;
use App\Support\Num;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    public function __construct(private RazorpayClient $gateway, private OrderWorkflow $workflow, private InventoryService $inventory) {}

    /** What the browser needs to open Razorpay Checkout. Reuses the open attempt if there is one. */
    public function start(Order $order): array
    {
        if ($order->status !== 'payment_processing') {
            throw new BusinessException('This order is not waiting for an online payment.', 'not_payable', 409);
        }
        $due = Num::paise($order->grand_total) - Num::paise($order->paid_total);
        $p = $order->payments()->where('provider', 'razorpay')->where('status', 'created')->whereNotNull('provider_order_id')->first();
        if (! $p) {
            $rz = $this->gateway->createOrder($due, $order->number);
            $p = $order->payments()->create(['provider' => 'razorpay', 'provider_order_id' => $rz['id'], 'amount' => Num::money($due), 'status' => 'created']);
        }

        return ['key' => config('shop.razorpay.key_id'), 'order_id' => $p->provider_order_id, 'amount' => $due, 'currency' => 'INR', 'name' => 'Khurana Plywood', 'description' => $order->number,
            'prefill' => ['name' => $order->customer_name, 'email' => $order->email, 'contact' => $order->phone]];
    }

    /** The browser says it paid. We check the signature, then ask Razorpay itself for the amount and status. */
    public function verify(Order $order, string $rzOrder, string $rzPayment, string $signature): Order
    {
        if (! $order->payments()->where('provider_order_id', $rzOrder)->exists() || ! $this->gateway->validCheckoutSignature($rzOrder, $rzPayment, $signature)) {
            throw new BusinessException('We could not verify this payment. If money was deducted it will show here shortly, or be returned by your bank.', 'bad_signature', 422);
        }
        $remote = $this->gateway->payment($rzPayment);
        if (($remote['order_id'] ?? null) !== $rzOrder) {
            throw new BusinessException('This payment belongs to a different order.', 'bad_payment', 422);
        }
        if ($remote['status'] === 'authorized') {
            $remote = $this->gateway->capture($rzPayment, (int) $remote['amount']);
        }
        if ($remote['status'] !== 'captured') {
            throw new BusinessException('Your bank has not confirmed this payment yet.', 'not_captured', 409);
        }

        return $this->captured($rzOrder, $rzPayment, (int) $remote['amount'], $remote['method'] ?? null);
    }

    /** Records money received, exactly once, whether the browser or the webhook gets here first. */
    public function captured(string $rzOrder, string $rzPayment, int $amount, ?string $method): Order
    {
        return DB::transaction(function () use ($rzOrder, $rzPayment, $amount, $method) {
            $attempt = Payment::where('provider_order_id', $rzOrder)->orderBy('id')->first() ?? throw new BusinessException('Unknown payment order.', 'unknown_payment', 404);
            $o = Order::lockForUpdate()->findOrFail($attempt->order_id);
            if (Payment::where('provider_payment_id', $rzPayment)->where('status', 'captured')->exists()) {
                return $o;
            }
            $row = Payment::where('provider_payment_id', $rzPayment)->first() ?? Payment::where('provider_order_id', $rzOrder)->where('status', '!=', 'captured')->whereNull('provider_payment_id')->first()
                ?? new Payment(['order_id' => $o->id, 'provider' => 'razorpay', 'provider_order_id' => $rzOrder]);
            $row->fill(['provider_payment_id' => $rzPayment, 'status' => 'captured', 'amount' => Num::money($amount), 'method' => $method, 'error' => null, 'captured_at' => now()])->save();
            $this->credit($o, $amount);

            $full = Num::paise($o->paid_total) >= Num::paise($o->grand_total);
            if ($o->status === 'payment_processing' && $full) {
                $this->workflow->set($o, 'confirmed', 'Payment received');
            } elseif ($o->status === 'cancelled' && $full && $o->payment_method === 'razorpay' && ! $o->confirmed_at) {
                // The customer paid just after the hold ran out. Keep the sale if the goods are still there.
                try {
                    $this->inventory->reserve($o);
                    $this->workflow->set($o, 'confirmed', 'Payment arrived after the hold expired; stock was still available');
                } catch (BusinessException) {
                    $o->update(['attention' => 'Paid after the order expired and stock is no longer available: refund or arrange stock.']);
                }
            } elseif (Num::paise($o->paid_total) !== Num::paise($o->grand_total)) {
                $o->update(['attention' => 'Amount paid does not match the order total.']);
            }

            return $o;
        });
    }

    private function credit(Order $o, int $amount): void
    {
        $paid = Num::paise($o->paid_total) + $amount;
        $o->update(['paid_total' => Num::money($paid), 'payment_status' => $paid >= Num::paise($o->grand_total) ? 'paid' : 'partially_paid']);
    }

    /** Cash, UPI at the counter, bank transfer or cheque, entered by staff. */
    public function recordManual(Order $order, string $provider, int $amount, ?string $reference): Payment
    {
        return DB::transaction(function () use ($order, $provider, $amount, $reference) {
            $o = Order::lockForUpdate()->findOrFail($order->id);
            if ($o->status === 'cancelled' || $amount <= 0 || $amount > Num::paise($o->grand_total) - Num::paise($o->paid_total)) {
                throw new BusinessException('The amount is more than what is due on this order.');
            }
            $p = $o->payments()->create(['provider' => $provider, 'status' => 'captured', 'amount' => Num::money($amount), 'reference' => $reference, 'recorded_by' => auth()->id(), 'captured_at' => now()]);
            $this->credit($o, $amount);

            return $p;
        });
    }

    /** The amount is set aside under the order lock before the gateway is called, so two clicks cannot refund twice. */
    public function refund(Order $order, int $amount, string $reason, string $key, string $method): Refund
    {
        $refund = DB::transaction(function () use ($order, $amount, $reason, $key, $method) {
            $o = Order::lockForUpdate()->findOrFail($order->id);
            if ($r = Refund::where('idempotency_key', $key)->first()) {
                return $r;
            }
            if ($amount <= 0 || $amount > Num::paise($o->paid_total) - Num::paise($o->refunded_total)) {
                throw new BusinessException('The refund is more than the amount still held for this order.');
            }
            $pay = null;
            if ($method === 'razorpay') {
                $pay = $o->payments()->where('provider', 'razorpay')->where('status', 'captured')->get()
                    ->first(fn ($p) => Num::paise($p->amount) - Num::paise((string) ($o->refunds()->where('payment_id', $p->id)->where('status', '!=', 'failed')->sum('amount') ?: 0)) >= $amount)
                    ?? throw new BusinessException('No single online payment covers this refund. Refund in parts or by bank transfer.');
            }
            $r = $o->refunds()->create(['payment_id' => $pay?->id, 'idempotency_key' => $key, 'amount' => Num::money($amount), 'method' => $method, 'status' => $pay ? 'pending' : 'processed', 'reason' => $reason, 'created_by' => auth()->id()]);
            $this->applyRefund($o, $amount);

            return $r;
        });
        if ($refund->status === 'pending' && ! $refund->provider_refund_id) {
            $rz = $this->gateway->refund(Payment::find($refund->payment_id)->provider_payment_id, Num::paise($refund->amount), $refund->idempotency_key);
            $refund->update(['provider_refund_id' => $rz['id'], 'status' => $rz['status'] === 'processed' ? 'processed' : 'pending']);
        }

        return $refund;
    }

    private function applyRefund(Order $o, int $delta): void
    {
        $back = Num::paise($o->refunded_total) + $delta;
        $paid = Num::paise($o->paid_total);
        $o->update(['refunded_total' => Num::money($back), 'payment_status' => match (true) { $back === 0 => $paid >= Num::paise($o->grand_total) ? 'paid' : 'partially_paid', $back >= $paid => 'refunded', default => 'partially_refunded' }]
            + ($back >= $paid ? ['attention' => null] : []));
        if ($back >= $paid && in_array($o->status, ['cancelled', 'returned'], true)) {
            $this->workflow->set($o, 'refunded', 'Refund issued');
        }
    }

    public function webhook(string $raw, string $signature, string $eventId): void
    {
        if (! $this->gateway->validWebhookSignature($raw, $signature)) {
            throw new BusinessException('Invalid signature.', 'bad_signature', 400);
        }
        $body = json_decode($raw, true);
        $eventId = $eventId ?: hash('sha256', $raw);
        DB::table('payment_events')->insertOrIgnore(['provider' => 'razorpay', 'event_id' => $eventId, 'type' => $body['event'] ?? 'unknown', 'payload' => $raw, 'created_at' => now(), 'updated_at' => now()]);
        DB::transaction(function () use ($body, $eventId) {
            $ev = PaymentEvent::where('provider', 'razorpay')->where('event_id', $eventId)->lockForUpdate()->first();
            if ($ev->processed_at) {
                return; // Razorpay delivers at least once; repeats are normal
            }
            $p = $body['payload']['payment']['entity'] ?? null;
            $r = $body['payload']['refund']['entity'] ?? null;
            $known = $p && Payment::where('provider_order_id', $p['order_id'] ?? '')->exists();
            match ($body['event'] ?? '') {
                'payment.captured', 'order.paid' => $known && $this->captured($p['order_id'], $p['id'], (int) $p['amount'], $p['method'] ?? null),
                'payment.failed' => $known && $this->failed($p),
                'refund.processed' => $r && Refund::where('provider_refund_id', $r['id'])->update(['status' => 'processed']),
                'refund.failed' => $r && $this->refundFailed($r['id']),
                default => null,
            };
            $ev->update(['processed_at' => now()]);
        });
    }

    /** A failed attempt never cancels the order: the customer can try again until the hold expires. */
    private function failed(array $p): void
    {
        $first = Payment::where('provider_order_id', $p['order_id'])->orderBy('id')->first();
        Payment::firstOrCreate(['provider_payment_id' => $p['id']], ['order_id' => $first->order_id, 'provider' => 'razorpay', 'provider_order_id' => $p['order_id'], 'status' => 'failed',
            'amount' => Num::money((int) $p['amount']), 'method' => $p['method'] ?? null, 'error' => mb_substr($p['error_description'] ?? 'Payment failed', 0, 300)]);
    }

    private function refundFailed(string $id): void
    {
        $r = Refund::where('provider_refund_id', $id)->first();
        if (! $r || $r->status === 'failed') {
            return;
        }
        $o = Order::lockForUpdate()->find($r->order_id);
        $r->update(['status' => 'failed']);
        $this->applyRefund($o, -Num::paise($r->amount));
        $o->update(['attention' => 'A refund failed at Razorpay. Please refund again or by bank transfer.']);
    }
}
