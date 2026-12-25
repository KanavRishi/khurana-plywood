<?php

namespace App\Domain\Catalogue;

use App\Domain\Pricing\PricingService;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Support\Num;

/** Turns catalogue records into what a particular viewer may see. Cost never appears; wholesale prices only for approved businesses. */
class ProductPresenter
{
    public const WITH = ['brand', 'category', 'images', 'variants.units', 'variants.stock', 'variants.attributeValues.attribute', 'attributeValues.attribute'];

    public function __construct(private PricingService $pricing, private CategoryTree $tree) {}

    public static function t(?array $i18n, string $field, ?string $fallback): ?string
    {
        return ($i18n[app()->getLocale()][$field] ?? null) ?: $fallback;
    }

    public function card(Product $p, ?User $u): array
    {
        $vs = $p->variants->where('is_active', true)->values();
        foreach ($vs as $v) {
            $v->setRelation('product', $p);
        }
        $prices = $vs->map(fn ($v) => [$v, $this->forViewer($v, $u)]);
        $low = $prices->sortBy(fn ($x) => Num::paise($x[1]['price']))->first();
        $axes = [];
        foreach ($vs as $v) {
            foreach ($v->attributeValues as $a) {
                $axes[$a->attribute->code][$a->value] = true;
            }
        }

        return ['id' => $p->id, 'slug' => $p->slug, 'name' => self::t($p->i18n, 'name', $p->name), 'summary' => self::t($p->i18n, 'summary', $p->summary), 'brand' => $p->brand?->only('name', 'slug'), 'category' => self::t($p->category->i18n, 'name', $p->category->name),
            'art' => $this->art($p), 'image' => $p->images->first()?->url, 'base_unit' => $p->base_unit, 'price' => $low[1] ?? null, 'price_varies' => $prices->pluck('1.price')->unique()->count() > 1,
            'variant_count' => $vs->count(), 'default_variant_id' => $low[0]->id ?? null, 'thicknesses' => array_map('strval', array_keys($axes['thickness'] ?? [])), 'in_stock' => $vs->contains(fn ($v) => $v->availableMilli() > 0),
            'rating' => (float) $p->rating_avg, 'rating_count' => $p->rating_count, 'is_featured' => $p->is_featured];
    }

    public function art(Product $p): array
    {
        return ['material' => $p->category->material, 'swatch' => $p->swatch, 'seed' => $p->id, 'shape' => $p->category->slug, 'finish' => $p->attributeValues->first(fn ($a) => $a->attribute->code === 'finish')?->value];
    }

    /** Price of one base unit, plus the wholesale offer when this viewer has one. */
    public function forViewer(ProductVariant $v, ?User $u): array
    {
        $one = $this->pricing->price($v, $u, 1000);
        $out = ['price' => Num::money($one['price']), 'mrp' => Num::money($one['mrp']), 'percent_off' => $one['mrp'] > 0 ? intdiv(100 * ($one['mrp'] - $one['price']), $one['mrp']) : 0, 'label' => $one['discount'], 'wholesale' => null];
        if ($u?->isWholesale() && $v->wholesale_price !== null) {
            $w = $this->pricing->price($v, $u, max(1000, Num::milli($v->wholesale_moq)));
            $out['wholesale'] = ['price' => Num::money($w['price']), 'min_quantity' => Num::plain($v->wholesale_moq), 'source' => $w['source']];
        }
        if ($v->area_sqft) {
            $out['per_sqft'] = Num::money(Num::mulDiv($one['price'], 1000, Num::milli($v->area_sqft)));
        }

        return $out;
    }

    public function variant(ProductVariant $v, Product $p, ?User $u): array
    {
        $v->setRelation('product', $p);
        $free = $v->availableMilli();
        $low = $free > 0 && $free <= max(5000, Num::milli($v->low_stock_threshold));
        $units = [['unit' => $p->base_unit, 'factor' => '1', 'price' => $this->forViewer($v, $u)['price']]];
        foreach ($v->units as $x) {
            $units[] = ['unit' => $x->unit, 'factor' => Num::plain($x->factor), 'price' => Num::money($this->pricing->price($v, $u, 1000, $x->unit)['price'])];
        }

        return ['id' => $v->id, 'sku' => $v->sku, 'label' => $v->label, 'description' => $v->description, 'weight_kg' => $v->weight_kg ? Num::plain($v->weight_kg) : null, 'area_sqft' => $v->area_sqft ? Num::plain($v->area_sqft) : null,
            'attributes' => $v->attributeValues->mapWithKeys(fn ($a) => [$a->attribute->code => $a->value])->all(), 'pricing' => $this->forViewer($v, $u), 'tiers' => $this->pricing->visibleTiers($v, $u),
            'units' => $units, 'stock' => $free <= 0 ? 'out' : ($low ? 'low' : 'in'), 'left' => $low ? Num::plain(Num::qty($free)) : null];
    }

    public function detail(Product $p, ?User $u): array
    {
        $vs = $p->variants->where('is_active', true)->values();
        $axes = [];
        foreach ($vs as $v) {
            foreach ($v->attributeValues->sortBy(fn ($a) => $a->attribute->position) as $a) {
                $axes[$a->attribute->code] ??= ['code' => $a->attribute->code, 'name' => self::t($a->attribute->i18n, 'name', $a->attribute->name), 'unit' => $a->attribute->unit, 'position' => $a->attribute->position, 'values' => []];
                $axes[$a->attribute->code]['values'][$a->value] = true;
            }
        }
        usort($axes, fn ($a, $b) => $a['position'] <=> $b['position']);
        foreach ($axes as &$ax) {
            $ax['values'] = array_map('strval', array_keys($ax['values']));
            natsort($ax['values']);
            $ax['values'] = array_values($ax['values']);
        }

        return $this->card($p, $u) + ['description' => self::t($p->i18n, 'description', $p->description), 'hsn_code' => $p->hsn_code, 'gst_rate' => Num::plain($p->gst_rate), 'allow_custom_size' => $p->allow_custom_size,
            'images' => $p->images->map(fn ($i) => ['url' => $i->url, 'alt' => $i->alt ?: $p->name, 'variant_id' => $i->variant_id])->all(), 'axes' => $axes, 'variants' => $vs->map(fn ($v) => $this->variant($v, $p, $u))->all(),
            'specs' => $p->attributeValues->sortBy(fn ($a) => $a->attribute->position)->map(fn ($a) => ['name' => self::t($a->attribute->i18n, 'name', $a->attribute->name), 'value' => trim($a->value.' '.$a->attribute->unit)])->values()->all(),
            'breadcrumbs' => array_reverse(array_map(fn ($id) => ['name' => self::t($this->tree->rows()[$id]->i18n, 'name', $this->tree->rows()[$id]->name), 'slug' => $this->tree->rows()[$id]->slug], $this->tree->ancestors($p->category_id))),
            'meta_title' => $p->meta_title, 'meta_description' => $p->meta_description, 'updated_at' => $p->updated_at->toIso8601String()];
    }
}
