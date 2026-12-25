<?php

namespace App\Domain\Catalogue;

use App\Models\Product;

class SearchIndex
{
    /** "18 mm, 8 × 4 ft" and "18mm 8x4" must meet in the middle. */
    public static function normalise(string $s): string
    {
        $s = mb_strtolower(str_replace(['×', '″', '"', '′'], ['x', 'in', 'in', 'ft'], $s));
        $s = preg_replace('/(\d)\s*(?:x|by)\s*(\d)/u', '$1x$2', $s);
        $s = preg_replace('/(\d)\s+(mm|cm|ft|in|kg|gm|inch|feet)\b/u', '$1$2', $s);
        $s = preg_replace('/\bfeet\b|(?<=\d)feet/u', 'ft', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    public static function rebuild(Product $p): void
    {
        $p->load('category.parent', 'brand', 'variants.attributeValues.attribute', 'attributeValues.attribute');
        $t = fn ($m) => $m ? [$m->name, ...array_map(fn ($l) => $l['name'] ?? '', array_values($m->i18n ?? []))] : [];
        $words = [...$t($p), ...$t($p->category), ...$t($p->category?->parent), $p->brand?->name, $p->summary, $p->hsn_code];
        foreach ($p->attributeValues as $a) {
            $words[] = $a->value.$a->attribute->unit;
        }
        foreach ($p->variants as $v) {
            array_push($words, $v->sku, $v->barcode, $v->label);
            foreach ($v->attributeValues as $a) {
                $words[] = $a->value.$a->attribute->unit;
            }
        }
        $p->updateQuietly(['search_text' => self::normalise(implode(' ', array_unique(array_filter($words)))), 'min_price' => $p->variants->where('is_active', true)->min(fn ($v) => (float) $v->price)]);
    }
}
