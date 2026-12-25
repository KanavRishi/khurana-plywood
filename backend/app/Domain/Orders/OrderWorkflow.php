<?php

namespace App\Domain\Orders;

use App\Domain\Inventory\InventoryService;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ReturnRequest;
use App\Models\Shipment;
use App\Notifications\OrderUpdated;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/** Every order status change goes through here. */
class OrderWorkflow
{
    /** Moves staff may make by hand. "Shipped" is reached by dispatching goods; "returned" and "refunded" by the returns process. */
    public const MOVES = [
        'pending' => ['confirmed'], 'payment_processing' => [], 'confirmed' => ['processing', 'packed'], 'processing' => ['packed'], 'packed' => ['ready_for_dispatch'],
        'ready_for_dispatch' => [], 'shipped' => ['out_for_delivery', 'delivered'], 'out_for_delivery' => ['delivered'], 'delivered' => [], 'cancelled' => [], 'returned' => [], 'refunded' => [],
    ];

    public const CANCELLABLE = ['pending', 'payment_processing', 'confirmed', 'processing', 'packed', 'ready_for_dispatch'];

    public const DISPATCHABLE = ['confirmed', 'processing', 'packed', 'ready_for_dispatch'];

    public function __construct(private InventoryService $inventory) {}

    private function locked(Order $o): Order { return Order::lockForUpdate()->findOrFail($o->id); }

    /** Low-level move. Callers hold the order lock and have checked the rule. */
    public function set(Order $o, string $to, ?string $note = null): void
    {
        $from = $o->status;
        $o->update(['status' => $to] + ($to === 'confirmed' ? ['confirmed_at' => now(), 'payment_expires_at' => null] : []));
        $o->history()->create(['from_status' => $from, 'to_status' => $to, 'note' => $note, 'user_id' => auth()->id(), 'created_at' => now()]);
        if ($to === 'confirmed') {
            foreach ($o->items()->with('variant')->get() as $i) {
                Product::whereKey($i->variant?->product_id)->increment('sales_count');
            }
        }
        DB::afterCommit(fn () => $this->announce($o));
    }

    public function announce(Order $o): void
    {
        $n = (new OrderUpdated($o->id, $o->status))->locale($o->locale);
        $o->user ? $o->user->notify($n) : Notification::route('mail', $o->email)->notify($n);
        \App\Jobs\SendWhatsAppOrderUpdate::dispatch($o->id, $o->status);
    }

    public function move(Order $order, string $to, ?string $note = null): Order
    {
        return DB::transaction(function () use ($order, $to, $note) {
            $o = $this->locked($order);
            if (! in_array($to, self::MOVES[$o->status] ?? [], true)) {
                throw new BusinessException('An order that is '.$this->say($o->status).' cannot be marked '.$this->say($to).'.', 'transition');
            }
            $this->set($o, $to, $note);
            if ($to === 'delivered') {
                $o->shipments()->whereNull('delivered_at')->update(['delivered_at' => now()]);
            }

            return $o;
        });
    }

    public function cancel(Order $order, string $reason, bool $byCustomer = false): Order
    {
        return DB::transaction(function () use ($order, $reason, $byCustomer) {
            $o = $this->locked($order);
            $allowed = $byCustomer ? ['pending', 'payment_processing', 'confirmed'] : self::CANCELLABLE;
            if (! in_array($o->status, $allowed, true) || $o->shipments()->exists()) {
                throw new BusinessException($byCustomer ? 'This order is already being prepared. Please contact us to change it.' : 'Goods have already left for this order. Use a return instead.', 'transition');
            }
            $this->inventory->release($o);
            if (Num::paise($o->paid_total) > Num::paise($o->refunded_total)) {
                $o->attention = 'Cancelled after payment: refund due.';
            }
            $this->set($o, 'cancelled', $reason);

            return $o;
        });
    }

    /** Unpaid online orders give their stock back once the hold runs out. */
    public function expireUnpaid(): int
    {
        $n = 0;
        foreach (Order::where('status', 'payment_processing')->where('payment_expires_at', '<', now())->pluck('id') as $id) {
            $n += DB::transaction(function () use ($id) {
                $o = Order::lockForUpdate()->find($id);
                if ($o->status !== 'payment_processing' || ! $o->payment_expires_at?->isPast()) {
                    return 0; // paid while we were waiting for the lock
                }
                $this->inventory->release($o);
                $this->set($o, 'cancelled', 'Payment was not completed in time.');

                return 1;
            });
        }

        return $n;
    }

    /** @param array $items [order_item_id => base quantity] ; part shipments are allowed */
    public function dispatch(Order $order, array $items, array $transport): Shipment
    {
        return DB::transaction(function () use ($order, $items, $transport) {
            $o = $this->locked($order);
            if (! in_array($o->status, self::DISPATCHABLE, true)) {
                throw new BusinessException('Confirm the order before dispatching it.', 'transition');
            }
            $s = Shipment::create($transport + ['number' => Sequence::monthly('SH'), 'order_id' => $o->id, 'dispatched_at' => now(), 'created_by' => auth()->id()]);
            $any = false;
            foreach ($o->items()->reorder('variant_id')->lockForUpdate()->get() as $item) {
                $qty = Num::milli($items[$item->id] ?? 0);
                if ($qty === 0) {
                    continue;
                }
                $left = Num::milli($item->base_quantity) - Num::milli($item->shipped_quantity);
                if ($qty < 0 || $qty > $left) {
                    throw new BusinessException("$item->product_name: only ".Num::plain(Num::qty($left)).' left to dispatch.');
                }
                if ($item->variant_id) {
                    $this->inventory->dispatch($item, $qty, $s);
                }
                $item->update(['shipped_quantity' => Num::qty(Num::milli($item->shipped_quantity) + $qty)]);
                $s->items()->create(['order_item_id' => $item->id, 'quantity' => Num::qty($qty)]);
                $any = true;
            }
            if (! $any) {
                throw new BusinessException('Enter a quantity for at least one item.');
            }
            $part = $o->items()->whereColumn('shipped_quantity', '<', 'base_quantity')->exists();
            if (! $part) {
                $this->set($o, 'shipped', "All goods dispatched ($s->number)");
            } else {
                $o->history()->create(['from_status' => $o->status, 'to_status' => $o->status, 'note' => "Part of the order dispatched ($s->number)", 'user_id' => auth()->id(), 'created_at' => now()]);
            }

            return $s;
        });
    }

    public function requestReturn(OrderItem $item, int $qty, string $reason, ?string $details): ReturnRequest
    {
        return DB::transaction(function () use ($item, $qty, $reason, $details) {
            $o = $this->locked($item->order);
            $item = OrderItem::lockForUpdate()->find($item->id);
            $delivered = $o->history()->where('to_status', 'delivered')->max('created_at');
            if (! $delivered || now()->subDays((int) \App\Support\Settings::get('return_window_days'))->gt($delivered)) {
                throw new BusinessException('Returns are only open for '.\App\Support\Settings::get('return_window_days').' days after delivery.');
            }
            $asked = Num::milli((string) (ReturnRequest::where('order_item_id', $item->id)->whereIn('status', ['requested', 'approved'])->sum('quantity') ?: 0));
            if ($qty <= 0 || $qty > Num::milli($item->shipped_quantity) - Num::milli($item->returned_quantity) - $asked) {
                throw new BusinessException('That is more than you can return for this item.');
            }

            return ReturnRequest::create(['number' => Sequence::monthly('RT'), 'order_id' => $o->id, 'order_item_id' => $item->id, 'quantity' => Num::qty($qty), 'reason' => $reason, 'details' => $details]);
        });
    }

    /** Goods are back in the shop: sellable pieces rejoin stock, damaged ones are kept apart. */
    public function receiveReturn(ReturnRequest $r, bool $sellable, int $locationId, ?string $note): void
    {
        DB::transaction(function () use ($r, $sellable, $locationId, $note) {
            $o = $this->locked($r->order);
            $r = ReturnRequest::lockForUpdate()->find($r->id);
            if ($r->status !== 'approved') {
                throw new BusinessException('Approve the return before receiving the goods.');
            }
            $item = OrderItem::lockForUpdate()->find($r->order_item_id);
            if ($item->variant_id) {
                $this->inventory->change($item->variant_id, $locationId, Num::milli($r->quantity), 'return', "Customer return $r->number", $r, $sellable ? 'on_hand' : 'damaged', $item->unit_cost);
            }
            $item->update(['returned_quantity' => Num::qty(Num::milli($item->returned_quantity) + Num::milli($r->quantity))]);
            $r->update(['status' => 'received', 'staff_note' => $note]);
            if (! $o->items()->whereColumn('returned_quantity', '<', 'base_quantity')->exists()) {
                $this->set($o, 'returned', 'All goods returned');
            }
        });
    }

    private function say(string $s): string { return str_replace('_', ' ', $s); }
}
