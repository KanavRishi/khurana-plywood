<?php

namespace App\Domain\Inventory;

use App\Models\Inventory;
use App\Models\InventoryLocation;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\StockReservation;
use App\Support\BusinessException;
use App\Support\Num;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * The only code allowed to write stock. Every write locks the stock row first and leaves a ledger entry.
 * Rows are always locked in (variant, location) order so two orders cannot deadlock.
 * Quantities are thousandths of the base unit.
 */
class InventoryService
{
    /** Creates the row if needed, then locks it until the transaction ends. */
    private function lock(int $variantId, int $locationId): Inventory
    {
        DB::table('inventory')->insertOrIgnore(['variant_id' => $variantId, 'location_id' => $locationId, 'created_at' => now(), 'updated_at' => now()]);

        return Inventory::where('variant_id', $variantId)->where('location_id', $locationId)->lockForUpdate()->firstOrFail();
    }

    public function change(int $variantId, int $locationId, int $delta, string $type, string $reason, ?Model $reference = null, string $bucket = 'on_hand', ?string $unitCost = null): InventoryMovement
    {
        if ($delta === 0) {
            throw new BusinessException('The quantity must not be zero.', 'stock');
        }

        return DB::transaction(function () use ($variantId, $locationId, $delta, $type, $reason, $reference, $bucket, $unitCost) {
            $row = $this->lock($variantId, $locationId);

            return $this->write($row, $delta, $type, $reason, $reference, $bucket, $unitCost);
        });
    }

    private function write(Inventory $row, int $delta, string $type, string $reason, ?Model $reference, string $bucket = 'on_hand', ?string $unitCost = null): InventoryMovement
    {
        $before = Num::milli($row->$bucket);
        $after = $before + $delta;
        $floor = $bucket === 'on_hand' ? Num::milli($row->reserved) : 0;
        if ($after < $floor) {
            throw new BusinessException($floor > 0
                ? 'Only '.Num::plain(Num::qty($before - $floor)).' can be removed; '.Num::plain($row->reserved).' is held for open orders.'
                : 'Not enough stock: only '.Num::plain(Num::qty($before)).' available.', 'stock');
        }
        $row->update([$bucket => Num::qty($after)]);

        return InventoryMovement::create([
            'variant_id' => $row->variant_id, 'location_id' => $row->location_id, 'bucket' => $bucket, 'type' => $type,
            'quantity' => Num::qty($delta), 'previous_quantity' => Num::qty($before), 'new_quantity' => Num::qty($after),
            'unit_cost' => $unitCost ?? ProductVariant::withTrashed()->whereKey($row->variant_id)->value('cost_price'),
            'reason' => $reason, 'reference_type' => $reference?->getMorphClass(), 'reference_id' => $reference?->getKey(),
            'user_id' => auth()->id(), 'created_at' => now(),
        ]);
    }

    /** Sets the counted quantity after a stock take. */
    public function setCount(int $variantId, int $locationId, int $counted, string $reason, string $type = 'adjustment'): ?InventoryMovement
    {
        return DB::transaction(function () use ($variantId, $locationId, $counted, $reason, $type) {
            $row = $this->lock($variantId, $locationId);
            $delta = $counted - Num::milli($row->on_hand);

            return $delta === 0 ? null : $this->write($row, $delta, $type, $reason, null);
        });
    }

    public function markDamaged(int $variantId, int $locationId, int $qty, string $reason): void
    {
        DB::transaction(function () use ($variantId, $locationId, $qty, $reason) {
            $row = $this->lock($variantId, $locationId);
            $this->write($row, -$qty, 'damage', $reason, null);
            $this->write($row, $qty, 'damage', $reason, null, 'damaged');
        });
    }

    public function transfer(int $variantId, int $from, int $to, int $qty, string $reason): void
    {
        if ($from === $to) {
            throw new BusinessException('Choose two different locations.', 'stock');
        }
        DB::transaction(function () use ($variantId, $from, $to, $qty, $reason) {
            $rows = [];
            foreach ([min($from, $to), max($from, $to)] as $loc) {
                $rows[$loc] = $this->lock($variantId, $loc);
            }
            $this->write($rows[$from], -$qty, 'transfer_out', $reason, null);
            $this->write($rows[$to], $qty, 'transfer_in', $reason, null);
        });
    }

    /** Holds stock for every line of an order, or fails without holding any. */
    public function reserve(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $locations = InventoryLocation::where('is_active', true)->pluck('is_default', 'id');
            $short = [];
            foreach ($order->items()->whereNotNull('variant_id')->reorder('variant_id')->orderBy('id')->get() as $item) {
                $need = Num::milli($item->base_quantity) - Num::milli($item->shipped_quantity);
                // Lock in location order, then draw from the default location first.
                $rows = Inventory::where('variant_id', $item->variant_id)->whereIn('location_id', $locations->keys())->orderBy('location_id')->lockForUpdate()->get()
                    ->sortByDesc(fn ($r) => (int) $locations[$r->location_id]);
                $free = $rows->sum(fn ($r) => Num::milli($r->on_hand) - Num::milli($r->reserved));
                if ($free < $need) {
                    $short[] = ['sku' => $item->sku, 'name' => trim("$item->product_name $item->variant_label"), 'available' => Num::plain(Num::qty($free))];

                    continue;
                }
                foreach ($rows as $row) {
                    $take = min($need, Num::milli($row->on_hand) - Num::milli($row->reserved));
                    if ($take <= 0) {
                        continue;
                    }
                    $row->update(['reserved' => Num::qty(Num::milli($row->reserved) + $take)]);
                    StockReservation::create(['order_id' => $order->id, 'order_item_id' => $item->id, 'variant_id' => $item->variant_id, 'location_id' => $row->location_id, 'quantity' => Num::qty($take)]);
                    $need -= $take;
                }
            }
            if ($short) {
                throw new BusinessException('Not enough stock for: '.implode('; ', array_map(fn ($s) => "$s[name] ($s[available] left)", $short)), 'out_of_stock', 409, ['items' => $short]);
            }
        });
    }

    /** Gives back whatever an order still holds. Safe to call twice. */
    public function release(Order $order): void
    {
        DB::transaction(function () use ($order) {
            foreach (StockReservation::where('order_id', $order->id)->where('status', 'active')->orderBy('variant_id')->orderBy('location_id')->lockForUpdate()->get() as $r) {
                $row = $this->lock($r->variant_id, $r->location_id);
                $row->update(['reserved' => Num::qty(Num::milli($row->reserved) - Num::milli($r->quantity))]);
                $r->update(['status' => 'released']);
            }
        });
    }

    /** Goods leave the shop: reserved stock becomes a sale in the ledger. */
    public function dispatch(OrderItem $item, int $qty, Model $reference): void
    {
        DB::transaction(function () use ($item, $qty, $reference) {
            foreach (StockReservation::where('order_item_id', $item->id)->where('status', 'active')->orderBy('location_id')->lockForUpdate()->get() as $r) {
                if ($qty === 0) {
                    break;
                }
                $held = Num::milli($r->quantity);
                $take = min($qty, $held);
                $row = $this->lock($r->variant_id, $r->location_id);
                $row->reserved = Num::qty(Num::milli($row->reserved) - $take);
                $this->write($row, -$take, 'sale', "Dispatched for {$item->order->number}", $reference, 'on_hand', $item->unit_cost);
                $r->update($take === $held ? ['status' => 'consumed'] : ['quantity' => Num::qty($held - $take)]);
                $qty -= $take;
            }
            if ($qty > 0) {
                throw new BusinessException("$item->product_name has less stock reserved than you are trying to dispatch.", 'stock');
            }
        });
    }
}
