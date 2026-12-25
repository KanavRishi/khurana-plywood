<?php

namespace App\Domain\Purchasing;

use App\Domain\Inventory\InventoryService;
use App\Models\GoodsReceivedNote;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Sequence;
use Illuminate\Support\Facades\DB;

class PurchasingService
{
    public function __construct(private InventoryService $inventory) {}

    public function save(?PurchaseOrder $po, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($po, $data) {
            if ($po && $po->status !== 'draft') {
                throw new BusinessException('Only draft purchase orders can be edited.');
            }
            $sub = $tax = 0;
            foreach ($data['items'] as $i) {
                $line = Num::mulDiv(Num::paise($i['unit_cost']), Num::milli($i['quantity']), 1000);
                $sub += $line;
                $tax += Num::percent($line, $i['gst_rate']);
            }
            $fields = ['supplier_id' => $data['supplier_id'], 'location_id' => $data['location_id'], 'expected_at' => $data['expected_at'] ?? null, 'notes' => $data['notes'] ?? null,
                'subtotal' => Num::money($sub), 'tax_total' => Num::money($tax), 'grand_total' => Num::money($sub + $tax)];
            $po ? $po->update($fields) : $po = PurchaseOrder::create($fields + ['number' => Sequence::monthly('PO'), 'created_by' => auth()->id(), 'status' => 'draft']);
            $po->items()->delete();
            foreach ($data['items'] as $i) {
                $po->items()->create(array_intersect_key($i, array_flip(['variant_id', 'quantity', 'unit_cost', 'gst_rate'])));
            }

            return $po->refresh();
        });
    }

    public function approve(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            $po = PurchaseOrder::lockForUpdate()->find($po->id);
            if ($po->status !== 'draft') {
                throw new BusinessException('This purchase order is already '.str_replace('_', ' ', $po->status).'.');
            }
            $po->update(['status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now()]);
        });
    }

    public function cancel(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            $po = PurchaseOrder::lockForUpdate()->find($po->id);
            if (! in_array($po->status, ['draft', 'approved'], true)) {
                throw new BusinessException('Goods have already been received against this order, so it cannot be cancelled.');
            }
            $po->update(['status' => 'cancelled']);
        });
    }

    /** Books goods in against an approved order, raises stock, and re-averages each item's cost. */
    public function receive(PurchaseOrder $po, array $data): GoodsReceivedNote
    {
        return DB::transaction(function () use ($po, $data) {
            $po = PurchaseOrder::with('supplier')->lockForUpdate()->findOrFail($po->id);
            if (! in_array($po->status, ['approved', 'partially_received'], true)) {
                throw new BusinessException('Approve the purchase order before receiving goods against it.');
            }
            $grn = GoodsReceivedNote::create(['number' => Sequence::monthly('GRN'), 'purchase_order_id' => $po->id, 'supplier_id' => $po->supplier_id, 'supplier_invoice_no' => $data['supplier_invoice_no'] ?? null,
                'supplier_invoice_date' => $data['supplier_invoice_date'] ?? null, 'amount_due' => 0, 'due_date' => now()->addDays($po->supplier->payment_days), 'received_by' => auth()->id()]);
            $lines = collect($data['items'])->keyBy('variant_id');
            $due = 0;
            foreach ($po->items()->orderBy('variant_id')->lockForUpdate()->get() as $item) {
                if (! $l = $lines->pull($item->variant_id)) {
                    continue;
                }
                $ok = Num::milli($l['accepted_quantity']);
                $bad = Num::milli($l['damaged_quantity'] ?? 0);
                if ($ok + $bad === 0) {
                    continue;
                }
                $got = Num::milli($item->received_quantity) + $ok + $bad;
                if ($got > Num::milli($item->quantity)) {
                    throw new BusinessException("{$item->variant->sku}: you are receiving more than was ordered.");
                }
                if ($ok > 0) {
                    $this->reaverage($item->variant_id, $ok, Num::paise($item->unit_cost));
                    $this->inventory->change($item->variant_id, $po->location_id, $ok, 'purchase', "Received on $grn->number", $grn, 'on_hand', $item->unit_cost);
                }
                if ($bad > 0) {
                    $this->inventory->change($item->variant_id, $po->location_id, $bad, 'purchase', "Arrived damaged on $grn->number", $grn, 'damaged', $item->unit_cost);
                }
                $item->update(['received_quantity' => Num::qty($got)]);
                $grn->items()->create(['variant_id' => $item->variant_id, 'accepted_quantity' => Num::qty($ok), 'damaged_quantity' => Num::qty($bad), 'unit_cost' => $item->unit_cost]);
                $line = Num::mulDiv(Num::paise($item->unit_cost), $ok, 1000);
                $due += $line + Num::percent($line, $item->gst_rate);
            }
            if ($lines->isNotEmpty()) {
                throw new BusinessException('Some items are not on this purchase order.');
            }
            if (! $grn->items()->exists()) {
                throw new BusinessException('Enter a received quantity for at least one item.');
            }
            $grn->update(['amount_due' => Num::money($due)]);
            $po->update(['status' => $po->items()->whereColumn('received_quantity', '<', 'quantity')->exists() ? 'partially_received' : 'received']);

            return $grn;
        });
    }

    /** Moving weighted average, using all sellable stock on hand before this receipt. */
    private function reaverage(int $variantId, int $qty, int $cost): void
    {
        $v = ProductVariant::withTrashed()->lockForUpdate()->find($variantId);
        $have = Num::milli((string) (DB::table('inventory')->where('variant_id', $variantId)->sum('on_hand') ?: 0));
        $v->update(['cost_price' => Num::money(Num::mulDiv(1, $have * Num::paise($v->cost_price) + $qty * $cost, $have + $qty))]);
    }

    public function returnToSupplier(array $d): PurchaseReturn
    {
        return DB::transaction(function () use ($d) {
            $r = PurchaseReturn::create($d + ['number' => Sequence::monthly('PR'), 'created_by' => auth()->id()]);
            $this->inventory->change($r->variant_id, $r->location_id, -Num::milli($r->quantity), 'purchase_return', "Returned to supplier on $r->number: $r->reason", $r, $r->bucket);

            return $r;
        });
    }
}
