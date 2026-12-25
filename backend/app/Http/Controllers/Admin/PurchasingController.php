<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Purchasing\PurchasingService;
use App\Http\Controllers\Controller;
use App\Models\GoodsReceivedNote;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PurchasingController extends Controller
{
    public function __construct(private PurchasingService $svc) {}

    public function index(Request $r)
    {
        return $this->page(PurchaseOrder::with('supplier:id,name')->withCount('items')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->when($r->query('supplier_id'), fn ($q, $s) => $q->where('supplier_id', $s))->when($r->query('q'), fn ($q, $s) => $q->where('number', 'ilike', "%$s%"))->latest('id')->paginate(25));
    }

    public function show(int $id)
    {
        $po = PurchaseOrder::with('supplier', 'location:id,name', 'items.variant.product:id,name,base_unit', 'receipts.items')->findOrFail($id);

        return ['data' => $po->toArray() + ['can_approve' => request()->user()->allows('purchases.approve') && $po->status === 'draft']];
    }

    public function save(Request $r, ?int $id = null)
    {
        $d = $r->validate(['supplier_id' => 'required|exists:suppliers,id', 'location_id' => 'required|exists:inventory_locations,id', 'expected_at' => 'nullable|date', 'notes' => 'nullable|string|max:2000', 'items' => 'required|array|min:1|max:200', 'items.*.variant_id' => 'required|distinct|exists:product_variants,id', 'items.*.quantity' => ['required', ...self::dec(3, true)], 'items.*.unit_cost' => ['required', ...self::dec()], 'items.*.gst_rate' => ['required', ...self::dec(), 'lte:40']], ['items.*.variant_id.distinct' => 'The same item is listed twice.']);

        return $this->show($this->svc->save($id ? PurchaseOrder::findOrFail($id) : null, $d)->id);
    }

    public function approve(int $id)
    {
        $this->svc->approve(PurchaseOrder::findOrFail($id));

        return $this->show($id);
    }

    public function cancel(int $id)
    {
        $this->svc->cancel(PurchaseOrder::findOrFail($id));

        return $this->show($id);
    }

    public function receive(Request $r, int $id)
    {
        $d = $r->validate(['supplier_invoice_no' => 'nullable|string|max:60', 'supplier_invoice_date' => 'nullable|date', 'items' => 'required|array', 'items.*.variant_id' => 'required|integer|distinct', 'items.*.accepted_quantity' => ['required', ...self::dec(3)], 'items.*.damaged_quantity' => ['nullable', ...self::dec(3)]]);
        $this->svc->receive(PurchaseOrder::findOrFail($id), $d);

        return $this->show($id);
    }

    /** One supplier with everything owed and paid. */
    public function supplier(int $id)
    {
        $s = Supplier::findOrFail($id);
        $grn = GoodsReceivedNote::with('purchaseOrder:id,number')->where('supplier_id', $id)->latest('id')->get();
        $pay = SupplierPayment::where('supplier_id', $id)->latest('paid_on')->get();
        $ret = PurchaseReturn::with('variant.product:id,name')->where('supplier_id', $id)->latest('id')->get();
        $billed = $grn->sum(fn ($g) => Num::paise($g->amount_due));
        $paid = $pay->sum(fn ($p) => Num::paise($p->amount));
        $back = $ret->sum(fn ($p) => Num::paise($p->amount));

        return ['data' => $s, 'totals' => ['billed' => Num::money($billed), 'paid' => Num::money($paid), 'returned' => Num::money($back), 'outstanding' => Num::money($billed - $paid - $back)], 'receipts' => $grn, 'payments' => $pay, 'returns' => $ret,
            'price_history' => DB::table('goods_received_items as i')->join('goods_received_notes as g', 'g.id', '=', 'i.goods_received_note_id')->join('product_variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->where('g.supplier_id', $id)->orderByDesc('g.id')->limit(100)->get(['v.sku', 'p.name', 'v.label', 'i.unit_cost', 'i.accepted_quantity', 'g.created_at as at', 'g.number'])];
    }

    public function pay(Request $r, int $id)
    {
        $d = $r->validate(['amount' => ['required', ...self::dec(2, true)], 'method' => 'required|in:cash,upi,bank_transfer,cheque', 'reference' => 'nullable|string|max:120', 'paid_on' => 'required|date|before_or_equal:today']);
        SupplierPayment::create($d + ['supplier_id' => Supplier::findOrFail($id)->id, 'created_by' => $r->user()->id]);

        return $this->supplier($id);
    }

    public function returnGoods(Request $r, int $id)
    {
        $d = $r->validate(['variant_id' => 'required|exists:product_variants,id', 'location_id' => 'required|exists:inventory_locations,id', 'bucket' => 'required|in:on_hand,damaged', 'quantity' => ['required', ...self::dec(3, true)], 'amount' => ['required', ...self::dec()], 'reason' => 'required|string|min:3|max:240']);
        $this->svc->returnToSupplier($d + ['supplier_id' => Supplier::findOrFail($id)->id]);

        return $this->supplier($id);
    }
}
