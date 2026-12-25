<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\InvoiceService;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Payments\PaymentService;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Shop\OrderController;
use App\Models\InventoryLocation;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Support\BusinessException;
use App\Support\Num;
use Illuminate\Http\Request;

class OrderAdminController extends Controller
{
    public function __construct(private OrderWorkflow $workflow, private PaymentService $payments) {}

    public function index(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:30', 'payment' => 'nullable|string|max:30', 'type' => 'nullable|in:retail,wholesale', 'from' => 'nullable|date', 'to' => 'nullable|date', 'attention' => 'nullable|boolean', 'user_id' => 'nullable|integer']);
        $q = Order::withCount('items')->latest('id')->when($d['status'] ?? null, fn ($x, $v) => $x->where('status', $v))->when($d['payment'] ?? null, fn ($x, $v) => $x->where(fn ($w) => $w->where('payment_status', $v)->orWhere('payment_method', $v)))->when($d['type'] ?? null, fn ($x, $v) => $x->where('customer_type', $v))
            ->when($d['from'] ?? null, fn ($x, $v) => $x->whereDate('created_at', '>=', $v))->when($d['to'] ?? null, fn ($x, $v) => $x->whereDate('created_at', '<=', $v))->when($d['attention'] ?? null, fn ($x) => $x->whereNotNull('attention'))->when($d['user_id'] ?? null, fn ($x, $v) => $x->where('user_id', $v));
        if ($s = trim($d['q'] ?? '')) {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhere('customer_name', 'ilike', $like)->orWhere('phone', 'like', $like)->orWhere('email', 'ilike', $like));
        }

        return $this->page($q->paginate(25), fn ($o) => $o->only('id', 'number', 'status', 'payment_status', 'payment_method', 'customer_name', 'customer_type', 'phone', 'grand_total', 'paid_total', 'items_count', 'fulfilment', 'attention') + ['at' => $o->created_at->toIso8601String()]);
    }

    public function show(Request $r, int $id)
    {
        $o = Order::with('items.variant.product.images', 'items.variant.product.category', 'history.user:id,name', 'payments', 'refunds', 'shipments.items', 'returns', 'invoice', 'notes.user:id,name', 'reservations')->findOrFail($id);
        $can = $r->user();
        $out = OrderController::present($o) + ['id' => $o->id, 'user_id' => $o->user_id, 'attention' => $o->attention, 'delivery_person' => $o->delivery_person, 'place_of_supply' => $o->place_of_supply, 'invoice_number' => $o->invoice?->number, 'notes' => $o->notes->map(fn ($n) => ['body' => $n->body, 'user' => $n->user?->name, 'at' => $n->created_at->toIso8601String()]),
            'moves' => $can->allows('orders.manage') ? OrderWorkflow::MOVES[$o->status] : [], 'can_dispatch' => $can->allows('orders.manage') && in_array($o->status, OrderWorkflow::DISPATCHABLE, true), 'staff_can_cancel' => $can->allows('orders.manage') && in_array($o->status, OrderWorkflow::CANCELLABLE, true) && $o->shipments->isEmpty(),
            'due' => Num::money(max(0, Num::paise($o->grand_total) - Num::paise($o->paid_total))), 'refundable' => Num::money(Num::paise($o->paid_total) - Num::paise($o->refunded_total)), 'return_requests' => $o->returns, 'payment_attempts' => $o->payments];
        foreach ($out['items'] as $k => $i) {
            $m = $o->items[$k];
            $out['items'][$k] += ['base_quantity' => Num::plain($m->base_quantity), 'left' => Num::plain(Num::qty(Num::milli($m->base_quantity) - Num::milli($m->shipped_quantity)))];
        }
        if ($can->allows('costs.view')) {
            $cost = $o->items->sum(fn ($i) => Num::mulDiv(Num::paise($i->unit_cost), Num::milli($i->base_quantity), 1000));
            $out['gross_profit'] = Num::money($o->items->sum(fn ($i) => Num::paise($i->taxable_value)) - $cost);
        }
        foreach ($out['history'] as $k => $h) {
            $out['history'][$k]['user'] = $o->history[$k]->user?->name;
        }

        return ['order' => $out];
    }

    public function move(Request $r, int $id)
    {
        $d = $r->validate(['status' => 'required|string|max:30', 'note' => 'nullable|string|max:300']);
        $this->workflow->move(Order::findOrFail($id), $d['status'], $d['note'] ?? null);

        return $this->show($r, $id);
    }

    public function cancel(Request $r, int $id)
    {
        $this->workflow->cancel(Order::findOrFail($id), $r->validate(['reason' => 'required|string|min:3|max:300'])['reason']);

        return $this->show($r, $id);
    }

    public function dispatch(Request $r, int $id)
    {
        $d = $r->validate(['items' => 'required|array', 'items.*' => self::dec(3), 'carrier' => 'nullable|string|max:80', 'tracking_number' => 'nullable|string|max:120', 'vehicle_number' => 'nullable|string|max:30', 'driver_phone' => 'nullable|string|max:20']);
        $this->workflow->dispatch(Order::findOrFail($id), $d['items'], array_diff_key($d, ['items' => 1]));

        return $this->show($r, $id);
    }

    public function update(Request $r, int $id)
    {
        $d = $r->validate(['delivery_person' => 'nullable|string|max:120', 'clear_attention' => 'boolean']);
        $o = Order::findOrFail($id);
        if (array_key_exists('delivery_person', $d)) {
            $o->delivery_person = $d['delivery_person'];
        }
        if ($d['clear_attention'] ?? false) {
            $o->attention = null;
        }
        $o->save();

        return $this->show($r, $id);
    }

    public function note(Request $r, int $id)
    {
        Order::findOrFail($id)->notes()->create(['body' => $r->validate(['body' => 'required|string|max:2000'])['body'], 'user_id' => $r->user()->id]);

        return $this->show($r, $id);
    }

    public function payment(Request $r, int $id)
    {
        $d = $r->validate(['amount' => ['required', ...self::dec(2, true)], 'provider' => 'required|in:cash,upi,bank_transfer,cheque', 'reference' => 'nullable|required_if:provider,bank_transfer,cheque,upi|string|max:120']);
        $this->payments->recordManual(Order::findOrFail($id), $d['provider'], Num::paise($d['amount']), $d['reference'] ?? null);

        return $this->show($r, $id);
    }

    public function refund(Request $r, int $id)
    {
        $d = $r->validate(['amount' => ['required', ...self::dec(2, true)], 'method' => 'required|in:razorpay,cash,upi,bank_transfer', 'reason' => 'required|string|min:3|max:240', 'key' => 'required|string|min:16|max:80']);
        $this->payments->refund(Order::findOrFail($id), Num::paise($d['amount']), $d['reason'], $d['key'], $d['method']);

        return $this->show($r, $id);
    }

    public function invoice(int $id, InvoiceService $inv)
    {
        $o = Order::with('items')->findOrFail($id);

        return $this->pdf($inv->pdf('pdf.invoice', ['o' => $o, 'inv' => $inv->issue($o)]), "invoice-$o->number");
    }

    public function packingSlip(int $id, InvoiceService $inv)
    {
        $o = Order::with('items')->findOrFail($id);

        return $this->pdf($inv->pdf('pdf.packing', ['o' => $o]), "packing-$o->number");
    }

    private function pdf(string $body, string $name) { return response($body, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"$name.pdf\""]); }

    public function returns(Request $r)
    {
        return $this->page(ReturnRequest::with('order:id,number,customer_name,phone', 'item:id,product_name,variant_label,sku')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(25));
    }

    public function handleReturn(Request $r, int $id)
    {
        $d = $r->validate(['action' => 'required|in:approve,reject,receive', 'note' => 'nullable|required_if:action,reject|string|max:300', 'sellable' => 'required_if:action,receive|boolean', 'location_id' => 'nullable|exists:inventory_locations,id']);
        $x = ReturnRequest::findOrFail($id);
        if ($d['action'] === 'receive') {
            $this->workflow->receiveReturn($x, $d['sellable'], (int) ($d['location_id'] ?? InventoryLocation::where('is_default', true)->value('id')), $d['note'] ?? null);
        } else {
            $n = ReturnRequest::whereKey($id)->where('status', 'requested')->update(['status' => $d['action'] === 'approve' ? 'approved' : 'rejected', 'staff_note' => $d['note'] ?? null, 'updated_at' => now()]);
            $n || throw new BusinessException('This return has already been handled.');
        }

        return ['ok' => true];
    }
}
