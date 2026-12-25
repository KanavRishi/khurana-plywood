<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Catalogue\CategoryTree;
use App\Domain\Catalogue\SearchIndex;
use App\Domain\Inventory\InventoryService;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryLocation;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Sheet;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CatalogueAdminController extends Controller
{
    public static function cleanI18n(?array $x): array
    {
        $out = [];
        foreach (['hi', 'pa'] as $l) {
            foreach (['name', 'summary', 'description', 'title', 'subtitle', 'cta'] as $f) {
                if (is_string($x[$l][$f] ?? null) && trim($x[$l][$f]) !== '') {
                    $out[$l][$f] = mb_substr(trim($x[$l][$f]), 0, 5000);
                }
            }
        }

        return $out;
    }

    public static function uniqueSlug(string $model, string $name): string
    {
        $base = Str::slug($name) ?: 'item';
        $slug = $base;
        for ($n = 2; (method_exists($model, 'withTrashed') ? $model::withTrashed() : $model::query())->where('slug', $slug)->exists(); $n++) {
            $slug = "$base-$n";
        }

        return $slug;
    }

    /** Small lists that fill the admin panel's dropdowns. */
    public function options()
    {
        return ['categories' => Category::orderBy('position')->get(['id', 'parent_id', 'name']), 'brands' => Brand::orderBy('name')->get(['id', 'name']), 'units' => config('shop.units'),
            'attributes' => Attribute::with('categories:id')->orderBy('position')->get()->map(fn ($a) => $a->only('id', 'code', 'name', 'unit', 'type', 'is_variant') + ['category_ids' => $a->categories->pluck('id')]),
            'locations' => InventoryLocation::where('is_active', true)->orderByDesc('is_default')->get(['id', 'name', 'code']), 'price_lists' => PriceList::get(['id', 'name']), 'suppliers' => \App\Models\Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name'])];
    }

    public function variantSearch(Request $r)
    {
        $words = array_filter(explode(' ', SearchIndex::normalise((string) $r->query('q'))));
        $q = ProductVariant::with('product:id,name,gst_rate,base_unit', 'stock')->whereHas('product', function ($p) use ($words) {
            foreach ($words as $w) {
                $p->where('search_text', 'ilike', '%'.addcslashes($w, '%_\\').'%');
            }
        });
        // Every word also has to fit the variant itself or its product name, so "marine 18" finds the 18 mm sheets.
        foreach ($words as $w) {
            $like = '%'.addcslashes($w, '%_\\').'%';
            $q->where(fn ($x) => $x->where('sku', 'ilike', $like)->orWhere('barcode', $w)->orWhereRaw("replace(replace(lower(label), ' ', ''), '×', 'x') like ?", [$like])->orWhereRelation('product', 'name', 'ilike', $like));
        }
        $cost = $r->user()->allows('costs.view') || $r->user()->allows('purchases.manage');

        return ['data' => $q->limit(20)->get()->map(fn ($v) => ['id' => $v->id, 'sku' => $v->sku, 'name' => $v->product->name, 'label' => $v->label, 'price' => $v->price, 'unit' => $v->product->base_unit, 'gst_rate' => $v->product->gst_rate, 'available' => Num::plain(Num::qty($v->availableMilli()))] + ($cost ? ['cost_price' => $v->cost_price] : []))];
    }

    // ---- categories ----

    public function categories() { return ['data' => Category::withCount('products')->with('attributeDefs:id')->orderBy('position')->orderBy('id')->get()->map(fn ($c) => $c->toArray() + ['attribute_ids' => $c->attributeDefs->pluck('id')])]; }

    public function saveCategory(Request $r, CategoryTree $tree, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'parent_id' => 'nullable|exists:categories,id', 'description' => 'nullable|string|max:2000', 'i18n' => 'nullable|array', 'material' => 'required|in:ply,laminate,hardware,profile,fastener,adhesive', 'is_visible' => 'boolean']);
        if ($id && ! empty($d['parent_id']) && in_array((int) $d['parent_id'], $tree->descendants($id), true)) {
            throw new BusinessException('A category cannot be placed inside itself.');
        }
        $d['i18n'] = self::cleanI18n($d['i18n'] ?? []);
        $c = $id ? Category::findOrFail($id) : new Category(['slug' => self::uniqueSlug(Category::class, $d['name']), 'position' => (int) Category::where('parent_id', $d['parent_id'] ?? null)->max('position') + 1]);
        $c->fill($d)->save();
        Product::where('category_id', $c->id)->get()->each(fn ($p) => SearchIndex::rebuild($p));

        return $this->categories();
    }

    public function orderCategories(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array', 'ids.*' => 'integer|exists:categories,id']);
        DB::transaction(function () use ($d) {
            foreach ($d['ids'] as $n => $id) {
                Category::whereKey($id)->update(['position' => $n]);
            }
        });

        return $this->categories();
    }

    public function deleteCategory(int $id)
    {
        $c = Category::withCount('products', 'children')->findOrFail($id);
        if ($c->products_count || $c->children_count || Product::onlyTrashed()->where('category_id', $id)->exists()) {
            throw new BusinessException('Move the products and sub-categories out first, or hide this category instead.', 'in_use', 409);
        }
        $c->delete();

        return $this->categories();
    }

    // ---- products ----

    public function index(Request $r, CategoryTree $tree)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|string', 'category_id' => 'nullable|integer', 'brand_id' => 'nullable|integer']);
        $q = Product::with('category:id,name,material', 'brand:id,name', 'images', 'variants.stock')->latest('id');
        foreach (array_filter(explode(' ', SearchIndex::normalise($d['q'] ?? ''))) as $w) {
            $q->where('search_text', 'ilike', '%'.addcslashes($w, '%_\\').'%');
        }
        if ($st = $d['status'] ?? null) {
            $st === 'scheduled' ? $q->where('status', 'published')->where('published_at', '>', now()) : $q->where('status', $st);
        }
        $q->when($d['category_id'] ?? null, fn ($x, $c) => $x->whereIn('category_id', $tree->descendants((int) $c)))->when($d['brand_id'] ?? null, fn ($x, $b) => $x->where('brand_id', $b));

        return $this->page($q->paginate(20), fn ($p) => $p->only('id', 'name', 'slug', 'status', 'is_featured', 'min_price', 'base_unit', 'swatch') + ['published_at' => $p->published_at?->toIso8601String(), 'category' => $p->category->name, 'material' => $p->category->material, 'brand' => $p->brand?->name, 'image' => $p->images->first()?->url,
            'variants' => $p->variants->count(), 'available' => Num::plain(Num::qty($p->variants->sum(fn ($v) => $v->availableMilli())))]);
    }

    public function show(Request $r, int $id)
    {
        $p = Product::with('attributeValues', 'images', 'variants.attributeValues', 'variants.units', 'variants.stock')->findOrFail($id);
        $cost = $r->user()->allows('costs.view');

        return ['data' => $p->only('id', 'category_id', 'brand_id', 'name', 'slug', 'summary', 'description', 'status', 'is_featured', 'show_when_out_of_stock', 'allow_custom_size', 'base_unit', 'hsn_code', 'gst_rate', 'swatch', 'meta_title', 'meta_description') + ['i18n' => (object) $p->i18n, 'published_at' => $p->published_at?->format('Y-m-d\TH:i'),
            'attributes' => (object) $p->attributeValues->pluck('value', 'attribute_id')->all(), 'images' => $p->images->map(fn ($i) => ['id' => $i->id, 'url' => $i->url, 'alt' => $i->alt, 'variant_id' => $i->variant_id]),
            'variants' => $p->variants->map(fn ($v) => $v->only('id', 'sku', 'barcode', 'description', 'mrp', 'price', 'wholesale_price', 'wholesale_moq', 'area_sqft', 'weight_kg', 'low_stock_threshold', 'lead_time_days', 'is_active') + ['label' => $v->label, 'cost_price' => $cost ? $v->cost_price : null, 'attributes' => (object) $v->attributeValues->pluck('value', 'attribute_id')->all(),
                'units' => $v->units->map(fn ($u) => $u->only('unit', 'factor', 'price')), 'available' => Num::plain(Num::qty($v->availableMilli()))])]];
    }

    public function save(Request $r, ?int $id = null)
    {
        $p = $id ? Product::with('variants')->findOrFail($id) : null;
        $d = $r->validate([
            'category_id' => 'required|exists:categories,id', 'brand_id' => 'nullable|exists:brands,id', 'name' => 'required|string|max:180', 'i18n' => 'nullable|array', 'summary' => 'nullable|string|max:300', 'description' => 'nullable|string|max:10000',
            'slug' => ['nullable', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:200', Rule::unique('products')->ignore($id)], 'status' => 'required|in:draft,published,unpublished,hidden', 'published_at' => 'nullable|date', 'is_featured' => 'boolean', 'show_when_out_of_stock' => 'boolean', 'allow_custom_size' => 'boolean',
            'base_unit' => ['required', Rule::in(config('shop.units'))], 'hsn_code' => 'nullable|regex:/^\d{4,8}$/', 'gst_rate' => ['required', ...self::dec(), 'lte:40'], 'swatch' => 'nullable|regex:/^#[0-9a-fA-F]{6}$/', 'meta_title' => 'nullable|string|max:180', 'meta_description' => 'nullable|string|max:300',
            'attributes' => 'nullable|array', 'attributes.*' => 'nullable|string|max:160',
            'variants' => 'required|array|min:1|max:200', 'variants.*.id' => 'nullable|integer', 'variants.*.sku' => 'required|distinct:ignore_case|regex:/^[A-Za-z0-9._\/-]{2,60}$/', 'variants.*.barcode' => 'nullable|string|max:60|distinct', 'variants.*.description' => 'nullable|string|max:500',
            'variants.*.mrp' => ['required', ...self::dec()], 'variants.*.price' => ['required', ...self::dec(), 'lte:variants.*.mrp'], 'variants.*.wholesale_price' => ['nullable', ...self::dec()], 'variants.*.cost_price' => ['nullable', ...self::dec()], 'variants.*.wholesale_moq' => ['nullable', ...self::dec(3, true)],
            'variants.*.area_sqft' => ['nullable', ...self::dec(3)], 'variants.*.weight_kg' => ['nullable', ...self::dec(3)], 'variants.*.low_stock_threshold' => ['nullable', ...self::dec(3)], 'variants.*.lead_time_days' => 'nullable|integer|between:0,365', 'variants.*.is_active' => 'boolean', 'variants.*.attributes' => 'nullable|array', 'variants.*.attributes.*' => 'nullable|string|max:160',
            'variants.*.units' => 'nullable|array|max:6', 'variants.*.units.*.unit' => ['required', Rule::in(config('shop.units'))], 'variants.*.units.*.factor' => ['required', ...self::dec(3, true)], 'variants.*.units.*.price' => ['nullable', ...self::dec()],
        ], ['variants.*.price.lte' => 'The selling price cannot be higher than the MRP.', 'variants.*.sku.distinct' => 'Two sizes have the same SKU.', 'variants.required' => 'Add at least one size or variation.']);
        $prices = $r->user()->allows('prices.manage');
        $costs = $prices && $r->user()->allows('costs.view');

        $p = DB::transaction(function () use ($d, $p, $prices, $costs) {
            $fields = array_diff_key($d, array_flip(['attributes', 'variants', 'i18n', 'slug'])) + ['i18n' => self::cleanI18n($d['i18n'] ?? [])];
            if (($d['slug'] ?? null) || ! $p) {
                $fields['slug'] = ($d['slug'] ?? null) ?: self::uniqueSlug(Product::class, $d['name']);
            }
            if ($d['status'] === 'published' && empty($d['published_at'])) {
                $fields['published_at'] = $p?->published_at ?? now();
            }
            $p ? $p->update($fields) : $p = Product::create($fields);
            $defs = Attribute::pluck('id')->flip();
            $this->setValues($p->attributeValues(), $d['attributes'] ?? [], $defs);

            $keep = [];
            foreach ($d['variants'] as $n => $x) {
                $v = ! empty($x['id']) ? $p->variants()->findOrFail($x['id']) : new ProductVariant(['product_id' => $p->id]);
                foreach (['sku', 'barcode'] as $f) {
                    if (! empty($x[$f]) && ProductVariant::withTrashed()->whereRaw("upper($f) = ?", [strtoupper($x[$f])])->when($v->id, fn ($q) => $q->where('id', '!=', $v->id))->exists()) {
                        throw \Illuminate\Validation\ValidationException::withMessages(["variants.$n.$f" => "$x[$f] is already used by another product."]);
                    }
                }
                $row = ['sku' => strtoupper($x['sku']), 'barcode' => ($x['barcode'] ?? null) ?: null, 'description' => $x['description'] ?? null, 'area_sqft' => ($x['area_sqft'] ?? null) ?: null, 'weight_kg' => ($x['weight_kg'] ?? null) ?: null, 'low_stock_threshold' => $x['low_stock_threshold'] ?? 0, 'lead_time_days' => $x['lead_time_days'] ?? 7, 'is_active' => $x['is_active'] ?? true, 'position' => $n];
                if ($prices || ! $v->exists) {
                    $row += ['mrp' => $x['mrp'], 'price' => $x['price'], 'wholesale_price' => ($x['wholesale_price'] ?? null) ?: null, 'wholesale_moq' => $x['wholesale_moq'] ?? 1];
                }
                if ($costs && isset($x['cost_price'])) {
                    $row['cost_price'] = $x['cost_price'];
                }
                $row['label'] = $this->label($x['attributes'] ?? []) ?: ($v->label ?: 'Standard');
                $v->fill($row)->save();
                $this->setValues($v->attributeValues(), $x['attributes'] ?? [], $defs);
                $v->units()->delete();
                foreach ($x['units'] ?? [] as $u) {
                    if ($u['unit'] !== $p->base_unit) {
                        $v->units()->create(['unit' => $u['unit'], 'factor' => $u['factor'], 'price' => ($u['price'] ?? null) ?: null]);
                    }
                }
                $keep[] = $v->id;
            }
            foreach ($p->variants()->with('stock')->whereNotIn('id', $keep)->get() as $v) {
                if ($v->stock->sum(fn ($s) => (float) $s->on_hand) > 0) {
                    throw new BusinessException("$v->sku still has stock. Adjust it to zero first, or switch the variation off.", 'in_use', 409);
                }
                $v->delete();
            }
            SearchIndex::rebuild($p);

            return $p;
        });

        return $this->show($r, $p->id);
    }

    private function setValues($rel, array $values, $defs): void
    {
        $rel->delete();
        foreach ($values as $id => $v) {
            if (trim((string) $v) !== '' && isset($defs[$id])) {
                $rel->create(['attribute_id' => $id, 'value' => trim($v)]);
            }
        }
    }

    private function label(array $values): string
    {
        $defs = Attribute::whereIn('id', array_keys(array_filter($values)))->orderBy('position')->get();

        return $defs->map(fn ($a) => trim($values[$a->id].' '.$a->unit))->implode(' · ');
    }

    public function destroy(int $id)
    {
        $p = Product::with('variants.stock')->findOrFail($id);
        if ($p->variants->sum(fn ($v) => (float) $v->stock->sum('on_hand')) > 0) {
            throw new BusinessException('This product still has stock. Unpublish it instead, or adjust the stock to zero first.', 'in_use', 409);
        }
        DB::transaction(function () use ($p) {
            $p->variants->each->delete();
            $p->delete();
        });

        return ['ok' => true];
    }

    public function bulkStatus(Request $r)
    {
        $d = $r->validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'status' => 'required|in:draft,published,unpublished,hidden']);
        foreach (Product::whereIn('id', $d['ids'])->get() as $p) {
            $p->update(['status' => $d['status']] + ($d['status'] === 'published' && ! $p->published_at ? ['published_at' => now()] : []));
        }

        return ['ok' => true];
    }

    // ---- images: always re-encoded, which strips location data and anything hidden in the file ----

    public function addImage(Request $r, int $id)
    {
        $r->validate(['image' => 'required|image|mimes:jpg,jpeg,png,webp|max:8192|dimensions:min_width=300,min_height=300,max_width=8000,max_height=8000', 'alt' => 'nullable|string|max:200', 'variant_id' => 'nullable|integer']);
        $p = Product::findOrFail($id);
        $src = @imagecreatefromstring(file_get_contents($r->file('image')->getRealPath())) ?: throw new BusinessException('We could not read this picture.');
        [$w, $h] = [imagesx($src), imagesy($src)];
        $k = min(1, 1600 / max($w, $h));
        $dst = imagescale($src, (int) round($w * $k), (int) round($h * $k), IMG_BICUBIC);
        imagepalettetotruecolor($dst);
        imagesavealpha($dst, true);
        ob_start();
        imagewebp($dst, null, 84);
        $path = "products/$p->id/".Str::random(24).'.webp';
        Storage::disk(config('shop.media_disk'))->put($path, ob_get_clean(), 'public');
        $p->images()->create(['path' => $path, 'alt' => $r->input('alt'), 'variant_id' => $r->input('variant_id') ? $p->variants()->findOrFail($r->input('variant_id'))->id : null, 'position' => (int) $p->images()->max('position') + 1]);

        return $this->show($r, $id);
    }

    public function orderImages(Request $r, int $id)
    {
        foreach ($r->validate(['ids' => 'required|array', 'ids.*' => 'integer'])['ids'] as $n => $img) {
            ProductImage::where('product_id', $id)->whereKey($img)->update(['position' => $n]);
        }

        return $this->show($r, $id);
    }

    public function deleteImage(Request $r, int $id, int $image)
    {
        $i = ProductImage::where('product_id', $id)->findOrFail($image);
        Storage::disk(config('shop.media_disk'))->delete($i->path);
        $i->delete();

        return $this->show($r, $id);
    }

    // ---- spreadsheets ----

    public const COLUMNS = ['sku', 'product', 'category', 'brand', 'unit', 'hsn', 'gst_rate', 'mrp', 'price', 'wholesale_price', 'wholesale_moq', 'low_stock_threshold', 'opening_stock'];

    public function export(Request $r)
    {
        $attrs = Attribute::where('is_variant', true)->orderBy('position')->get();
        $rows = (function () use ($attrs) {
            foreach (ProductVariant::with('product.category', 'product.brand', 'attributeValues', 'stock')->whereHas('product')->orderBy('product_id')->lazy(300) as $v) {
                $vals = $v->attributeValues->pluck('value', 'attribute_id');
                yield [$v->sku, $v->product->name, $v->product->category->name, $v->product->brand?->name, $v->product->base_unit, $v->product->hsn_code, $v->product->gst_rate, $v->mrp, $v->price, $v->wholesale_price, $v->wholesale_moq, $v->low_stock_threshold, '', ...$attrs->map(fn ($a) => $vals[$a->id] ?? '')];
            }
        })();
        $f = $r->query('format') === 'xlsx' ? 'xlsx' : 'csv';

        return response()->download(Sheet::write($f, [...self::COLUMNS, ...$attrs->pluck('code')], $rows), "products.$f")->deleteFileAfterSend();
    }

    /** A known SKU has its prices updated; a new SKU is created as a draft. All or nothing: one bad row stops the file. */
    public function import(Request $r, InventoryService $stock)
    {
        $d = $r->validate(['file' => 'required|file|max:5120|extensions:csv,xlsx', 'dry_run' => 'boolean']);
        $rows = Sheet::read($d['file']->getRealPath(), $d['file']->getClientOriginalExtension(), 5000);
        $head = array_map(fn ($h) => strtolower(trim($h, " \t\u{FEFF}")), array_shift($rows) ?? []);
        if (! in_array('sku', $head, true)) {
            throw new BusinessException('The first row must hold column names, including "sku". Export the product list to see the format.');
        }
        $attrs = Attribute::where('is_variant', true)->get()->keyBy('code');
        $cats = Category::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $brands = Brand::pluck('id', 'name')->mapWithKeys(fn ($id, $n) => [mb_strtolower($n) => $id]);
        $loc = InventoryLocation::where('is_default', true)->value('id');
        $canStock = $r->user()->allows('inventory.adjust');
        $errors = [];
        $made = $changed = 0;
        DB::beginTransaction();
        try {
            $touched = [];
            foreach ($rows as $n => $row) {
                $x = array_combine($head, array_pad(array_slice($row, 0, count($head)), count($head), ''));
                if (trim($x['sku']) === '') {
                    continue;
                }
                $bad = function (string $m) use (&$errors, $n, $x) { $errors[] = ['row' => $n + 2, 'sku' => $x['sku'], 'message' => $m]; };
                $num = array_filter(array_intersect_key($x, array_flip(['mrp', 'price', 'wholesale_price', 'wholesale_moq', 'low_stock_threshold', 'gst_rate', 'opening_stock'])), fn ($v) => $v !== '');
                foreach ($num as $k => $v) {
                    if (! preg_match('/^\d{1,9}(\.\d{1,3})?$/', $v)) {
                        $bad("$k is not a number");

                        continue 2;
                    }
                }
                $v = ProductVariant::whereRaw('upper(sku) = ?', [strtoupper($x['sku'])])->first();
                $prices = array_intersect_key($num, array_flip(['mrp', 'price', 'wholesale_price', 'wholesale_moq', 'low_stock_threshold']));
                if ((float) ($prices['price'] ?? $v?->price ?? 0) > (float) ($prices['mrp'] ?? $v?->mrp ?? 0)) {
                    $bad('price is higher than mrp');

                    continue;
                }
                if ($v) {
                    $v->update($prices);
                    $changed++;
                } else {
                    $cat = $cats[mb_strtolower($x['category'] ?? '')] ?? null;
                    if (! $cat || ($x['product'] ?? '') === '' || ! isset($num['mrp'], $num['price'])) {
                        $bad($cat ? 'new items need product, mrp and price' : 'category "'.($x['category'] ?? '').'" does not exist');

                        continue;
                    }
                    $brand = ($x['brand'] ?? '') === '' ? null : ($brands[mb_strtolower($x['brand'])] ??= Brand::create(['name' => $x['brand'], 'slug' => self::uniqueSlug(Brand::class, $x['brand'])])->id);
                    $p = Product::where('name', $x['product'])->where('category_id', $cat)->where('brand_id', $brand)->first() ?? Product::create(['name' => $x['product'], 'category_id' => $cat, 'brand_id' => $brand, 'slug' => self::uniqueSlug(Product::class, $x['product']), 'status' => 'draft',
                        'base_unit' => in_array($x['unit'] ?? '', config('shop.units'), true) ? $x['unit'] : 'piece', 'hsn_code' => ($x['hsn'] ?? '') ?: null, 'gst_rate' => $num['gst_rate'] ?? 18]);
                    $vals = [];
                    foreach ($attrs as $code => $a) {
                        if (($x[$code] ?? '') !== '') {
                            $vals[$a->id] = $x[$code];
                        }
                    }
                    $v = ProductVariant::create($prices + ['product_id' => $p->id, 'sku' => strtoupper($x['sku']), 'label' => $this->label($vals) ?: 'Standard', 'position' => $p->variants()->count()]);
                    $this->setValues($v->attributeValues(), $vals, $attrs->pluck('id')->flip());
                    if ($canStock && ($num['opening_stock'] ?? 0) > 0) {
                        $stock->change($v->id, $loc, Num::milli($num['opening_stock']), 'opening', 'Opening stock from import');
                    }
                    $made++;
                }
                $touched[$v->product_id] = true;
            }
            foreach (Product::whereIn('id', array_keys($touched))->get() as $p) {
                SearchIndex::rebuild($p);
            }
            $errors || ($d['dry_run'] ?? false) ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return ['created' => $made, 'updated' => $changed, 'errors' => array_slice($errors, 0, 100), 'saved' => ! $errors && ! ($d['dry_run'] ?? false)];
    }

    // ---- negotiated price lists ----

    public function priceListItems(int $id) { return ['data' => PriceList::findOrFail($id)->items()->with('variant.product:id,name')->get()->map(fn ($i) => ['id' => $i->id, 'variant_id' => $i->variant_id, 'sku' => $i->variant->sku, 'name' => $i->variant->product->name, 'label' => $i->variant->label, 'retail' => $i->variant->price, 'wholesale' => $i->variant->wholesale_price, 'price' => $i->price])]; }

    public function savePriceListItem(Request $r, int $id)
    {
        $d = $r->validate(['variant_id' => 'required|exists:product_variants,id', 'price' => ['nullable', ...self::dec(2, true)]]);
        $l = PriceList::findOrFail($id);
        ($d['price'] ?? null) === null ? $l->items()->where('variant_id', $d['variant_id'])->get()->each->delete() : $l->items()->updateOrCreate(['variant_id' => $d['variant_id']], ['price' => $d['price']]);

        return $this->priceListItems($id);
    }
}
