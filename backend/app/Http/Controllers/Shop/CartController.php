<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Cart\CartService;
use App\Domain\Catalogue\ProductPresenter;
use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Support\BusinessException;
use App\Support\Num;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function __construct(private CartService $carts, private ProductPresenter $present) {}

    public function show(Request $r)
    {
        $d = $r->validate(['pincode' => ['nullable', 'regex:/^[1-9]\d{5}$/'], 'fulfilment' => 'nullable|in:delivery,pickup']);

        return $this->render($d['pincode'] ?? null, $d['fulfilment'] ?? 'delivery');
    }

    private function render(?string $pin = null, string $fulfilment = 'delivery'): array
    {
        $cart = $this->carts->current();
        $s = $this->carts->summary($cart, auth()->user(), $pin, $fulfilment);
        $line = function (array $l) {
            $v = $l['variant'];
            $i = $l['item'];
            if (isset($l['unavailable'])) {
                return ['id' => $i->id, 'unavailable' => true, 'name' => $v?->product->name ?? '', 'label' => $v?->label];
            }
            $p = $v->product;

            return ['id' => $i->id, 'variant_id' => $v->id, 'slug' => $p->slug, 'name' => ProductPresenter::t($p->i18n, 'name', $p->name), 'label' => $v->label, 'sku' => $v->sku, 'brand' => $p->brand?->name, 'image' => $p->images->first()?->url,
                'art' => ['material' => $p->category->material, 'swatch' => $p->swatch, 'seed' => $p->id, 'shape' => $p->category->slug], 'unit' => $l['unit'], 'factor' => Num::plain(Num::qty($l['factor'])), 'quantity' => Num::plain($i->quantity), 'mrp' => Num::money($l['mrp']), 'price' => Num::money($l['price']),
                'total' => Num::money($l['total']), 'source' => $l['source'], 'discount_label' => $l['discount_label'] ?? null, 'wholesale_moq' => auth()->user()?->isWholesale() && $v->wholesale_price ? Num::plain($v->wholesale_moq) : null];
        };

        return ['lines' => array_map($line, $s['lines']), 'saved' => array_map($line, $s['saved']), 'issues' => $s['issues'], 'count' => count($s['lines']), 'mrp_total' => Num::money($s['mrp_total']), 'subtotal' => Num::money($s['subtotal']),
            'coupon' => $s['coupon']?->code, 'coupon_error' => $s['coupon_error'], 'coupon_discount' => Num::money($s['coupon_discount']), 'delivery' => ['charge' => $s['delivery']['charge'] === null ? null : Num::money($s['delivery']['charge'])] + $s['delivery'],
            'tax' => Num::money($s['tax']), 'total' => Num::money($s['total'])];
    }

    public function add(Request $r)
    {
        $d = $r->validate(['variant_id' => 'required|integer', 'quantity' => ['required', ...self::dec(3, true)], 'unit' => 'nullable|string|max:20']);
        $this->put((int) $d['variant_id'], $d['unit'] ?? null, Num::milli($d['quantity']));

        return $this->render();
    }

    private function put(int $variantId, ?string $unit, int $qty): void
    {
        $v = ProductVariant::with('product.category', 'units', 'stock')->find($variantId) ?? throw new BusinessException('This item is no longer available.', 'unavailable');
        $unit = $unit ?: $v->product->base_unit;
        $cart = $this->carts->current(true);
        $row = $cart->items()->firstOrNew(['variant_id' => $v->id, 'unit' => $unit]);
        $qty += $row->exists && ! $row->saved_for_later ? Num::milli($row->quantity) : 0;
        $this->carts->assertBuyable($v, $unit, $qty);
        $row->fill(['quantity' => Num::qty($qty), 'saved_for_later' => false])->save();
        $cart->touch();
    }

    private function item(int $id): CartItem
    {
        return $this->carts->current()?->items()->whereKey($id)->first() ?? abort(404);
    }

    public function update(Request $r, int $id)
    {
        $d = $r->validate(['quantity' => ['sometimes', ...self::dec(3, true)], 'saved_for_later' => 'sometimes|boolean']);
        $i = $this->item($id);
        if (isset($d['quantity']) || ($d['saved_for_later'] ?? null) === false) {
            $qty = Num::milli($d['quantity'] ?? $i->quantity);
            $this->carts->assertBuyable($i->variant()->with('product.category', 'units', 'stock')->firstOrFail(), $i->unit, $qty);
        }
        $i->update($d);

        return $this->render();
    }

    public function remove(int $id)
    {
        $this->item($id)->delete();

        return $this->render();
    }

    public function coupon(Request $r)
    {
        $code = strtoupper(trim((string) ($r->validate(['code' => 'nullable|string|max:40'])['code'] ?? '')));
        $cart = $this->carts->current(true);
        $old = $cart->coupon_code;
        $cart->update(['coupon_code' => $code ?: null]);
        $out = $this->render();
        if ($code && $out['coupon_error']) {
            $cart->update(['coupon_code' => $old === $code ? null : $old]);
            throw new BusinessException($out['coupon_error'], 'coupon');
        }

        return $out;
    }

    /** Bulk order: a CSV or Excel sheet, or pasted lines, of SKU and quantity. Good rows are added; the rest are reported. */
    public function bulk(Request $r)
    {
        $d = $r->validate(['file' => 'nullable|file|max:2048|extensions:csv,xlsx', 'text' => 'nullable|string|max:20000']);
        $rows = isset($d['file']) ? \App\Support\Sheet::read($d['file']->getRealPath(), $d['file']->getClientOriginalExtension(), 500) : array_map(fn ($l) => preg_split('/[\s,;\t]+/', trim($l)), preg_split('/\R/', trim($d['text'] ?? '')));
        $errors = [];
        $added = 0;
        foreach ($rows as $n => $row) {
            $sku = trim((string) ($row[0] ?? ''));
            $qty = trim((string) ($row[1] ?? ''));
            if ($sku === '' || ($n === 0 && strcasecmp($sku, 'sku') === 0)) {
                continue;
            }
            try {
                $id = ProductVariant::whereRaw('upper(sku) = ?', [strtoupper($sku)])->value('id') ?? throw new BusinessException('We do not have this SKU.');
                if (! preg_match('/^\d{1,7}(\.\d{1,3})?$/', $qty)) {
                    throw new BusinessException('The quantity is not a number.');
                }
                $this->put($id, null, Num::milli($qty));
                $added++;
            } catch (BusinessException $e) {
                $errors[] = ['row' => $n + 1, 'sku' => $sku, 'message' => $e->getMessage()];
            }
        }

        return ['added' => $added, 'errors' => $errors, 'cart' => $this->render()];
    }
}
