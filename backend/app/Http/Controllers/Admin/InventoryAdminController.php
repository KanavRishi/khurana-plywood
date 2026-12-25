<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalogue\SearchIndex;
use App\Domain\Inventory\InventoryService;
use App\Http\Controllers\Controller;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InventoryAdminController extends Controller
{
    public function __construct(private InventoryService $stock) {}

    public function index(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'filter' => 'nullable|in:low,out,damaged', 'location_id' => 'nullable|integer']);
        $cost = $r->user()->allows('costs.view');
        $agg = DB::table('inventory')->when($d['location_id'] ?? null, fn ($q, $l) => $q->where('location_id', $l))->groupBy('variant_id')->selectRaw('variant_id, sum(on_hand) on_hand, sum(reserved) reserved, sum(damaged) damaged');
        $q = ProductVariant::query()->join('products', 'products.id', '=', 'product_variants.product_id')->whereNull('products.deleted_at')->leftJoinSub($agg, 's', 's.variant_id', '=', 'product_variants.id')
            ->selectRaw('product_variants.*, products.name product_name, products.base_unit, coalesce(s.on_hand,0) on_hand, coalesce(s.reserved,0) reserved, coalesce(s.damaged,0) damaged');
        foreach (array_filter(explode(' ', SearchIndex::normalise($d['q'] ?? ''))) as $w) {
            $like = '%'.addcslashes($w, '%_\\').'%';
            $q->where(fn ($x) => $x->where('product_variants.sku', 'ilike', $like)->orWhere('barcode', $w)->orWhere('products.name', 'ilike', $like)->orWhereRaw("replace(replace(lower(label), ' ', ''), '×', 'x') like ?", [$like]));
        }
        match ($d['filter'] ?? null) {
            'low' => $q->whereRaw('coalesce(s.on_hand,0) - coalesce(s.reserved,0) <= low_stock_threshold AND coalesce(s.on_hand,0) - coalesce(s.reserved,0) > 0'), 'out' => $q->whereRaw('coalesce(s.on_hand,0) - coalesce(s.reserved,0) <= 0'), 'damaged' => $q->whereRaw('coalesce(s.damaged,0) > 0'), default => null,
        };
        $p = $q->orderBy('products.name')->orderBy('product_variants.position')->paginate(30);

        return $this->page($p, fn ($v) => ['id' => $v->id, 'product_id' => $v->product_id, 'sku' => $v->sku, 'barcode' => $v->barcode, 'name' => $v->product_name, 'label' => $v->label, 'unit' => $v->base_unit, 'on_hand' => Num::plain($v->on_hand), 'reserved' => Num::plain($v->reserved), 'damaged' => Num::plain($v->damaged), 'available' => Num::plain(Num::qty(Num::milli($v->on_hand) - Num::milli($v->reserved))),
            'threshold' => Num::plain($v->low_stock_threshold), 'price' => $v->price] + ($cost ? ['cost' => $v->cost_price, 'value' => Num::money(Num::mulDiv(Num::paise($v->cost_price), Num::milli($v->on_hand), 1000))] : []));
    }

    public function movements(Request $r)
    {
        $d = $r->validate(['variant_id' => 'nullable|integer', 'type' => 'nullable|string|max:30', 'from' => 'nullable|date', 'to' => 'nullable|date']);
        $q = InventoryMovement::with('variant.product:id,name', 'user:id,name', 'location:id,name')->when($d['variant_id'] ?? null, fn ($x, $v) => $x->where('variant_id', $v))->when($d['type'] ?? null, fn ($x, $v) => $x->where('type', $v))
            ->when($d['from'] ?? null, fn ($x, $v) => $x->whereDate('created_at', '>=', $v))->when($d['to'] ?? null, fn ($x, $v) => $x->whereDate('created_at', '<=', $v))->latest('id');

        return $this->page($q->paginate(30), fn ($m) => ['id' => $m->id, 'at' => $m->created_at->toIso8601String(), 'sku' => $m->variant->sku, 'name' => $m->variant->product->name, 'label' => $m->variant->label, 'location' => $m->location->name, 'bucket' => $m->bucket, 'type' => $m->type,
            'quantity' => Num::plain($m->quantity), 'previous' => Num::plain($m->previous_quantity), 'new' => Num::plain($m->new_quantity), 'reason' => $m->reason, 'user' => $m->user?->name ?? 'System']);
    }

    public function adjust(Request $r)
    {
        $d = $r->validate(['variant_id' => 'required|exists:product_variants,id', 'location_id' => 'required|exists:inventory_locations,id', 'action' => 'required|in:add,remove,count,damage,scrap,transfer,opening', 'quantity' => ['required', ...self::dec(3)], 'to_location_id' => 'required_if:action,transfer|nullable|exists:inventory_locations,id', 'reason' => 'required|string|min:3|max:240']);
        [$v, $l, $q] = [(int) $d['variant_id'], (int) $d['location_id'], Num::milli($d['quantity'])];
        if ($q === 0 && $d['action'] !== 'count') {
            throw new BusinessException('Enter a quantity above zero.');
        }
        match ($d['action']) {
            'add' => $this->stock->change($v, $l, $q, 'adjustment', $d['reason']), 'opening' => $this->stock->change($v, $l, $q, 'opening', $d['reason']), 'remove' => $this->stock->change($v, $l, -$q, 'adjustment', $d['reason']), 'count' => $this->stock->setCount($v, $l, $q, $d['reason']),
            'damage' => $this->stock->markDamaged($v, $l, $q, $d['reason']), 'scrap' => $this->stock->change($v, $l, -$q, 'damage', $d['reason'], null, 'damaged'), 'transfer' => $this->stock->transfer($v, $l, (int) $d['to_location_id'], $q, $d['reason']),
        };

        return ['ok' => true];
    }

    public function export(Request $r)
    {
        $f = $r->query('format') === 'xlsx' ? 'xlsx' : 'csv';
        $rows = DB::table('inventory')->join('product_variants as v', 'v.id', '=', 'inventory.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->join('inventory_locations as l', 'l.id', '=', 'inventory.location_id')->orderBy('v.sku')->get(['v.sku', 'p.name', 'v.label', 'l.code', 'on_hand', 'reserved', 'damaged'])->map(fn ($x) => (array) $x);

        return response()->download(Sheet::write($f, ['sku', 'product', 'variation', 'location', 'counted_quantity', 'reserved', 'damaged'], $rows), "stock.$f")->deleteFileAfterSend();
    }

    /** Stock-take upload: each row states what was counted. Nothing is saved if any row is wrong. */
    public function import(Request $r)
    {
        $d = $r->validate(['file' => 'required|file|max:5120|extensions:csv,xlsx', 'reason' => 'required|string|min:3|max:200']);
        $rows = Sheet::read($d['file']->getRealPath(), $d['file']->getClientOriginalExtension(), 5000);
        $head = array_map(fn ($h) => strtolower(trim($h, " \t\u{FEFF}")), array_shift($rows) ?? []);
        [$s, $q, $l] = [array_search('sku', $head), array_search('counted_quantity', $head), array_search('location', $head)];
        if ($s === false || $q === false) {
            throw new BusinessException('The file needs the columns "sku" and "counted_quantity". Export the stock list to see the format.');
        }
        $locs = DB::table('inventory_locations')->pluck('id', 'code');
        $default = DB::table('inventory_locations')->where('is_default', true)->value('id');
        $errors = [];
        $changed = 0;
        DB::beginTransaction();
        foreach ($rows as $n => $row) {
            if (($row[$s] ?? '') === '') {
                continue;
            }
            try {
                $v = ProductVariant::whereRaw('upper(sku) = ?', [strtoupper($row[$s])])->value('id') ?? throw new BusinessException('Unknown SKU');
                preg_match('/^\d{1,9}(\.\d{1,3})?$/', $row[$q] ?? '') || throw new BusinessException('Quantity is not a number');
                $loc = $l !== false && ($row[$l] ?? '') !== '' ? ($locs[$row[$l]] ?? throw new BusinessException('Unknown location')) : $default;
                $changed += $this->stock->setCount($v, $loc, Num::milli($row[$q]), $d['reason']) ? 1 : 0;
            } catch (BusinessException $e) {
                $errors[] = ['row' => $n + 2, 'sku' => $row[$s], 'message' => $e->getMessage()];
            }
        }
        $errors ? DB::rollBack() : DB::commit();

        return ['updated' => $changed, 'errors' => array_slice($errors, 0, 100), 'saved' => ! $errors];
    }
}
