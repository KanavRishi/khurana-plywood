<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Catalogue\CategoryTree;
use App\Domain\Catalogue\ProductPresenter;
use App\Domain\Catalogue\SearchIndex;
use App\Http\Controllers\Controller;
use App\Models\Attribute;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CatalogueController extends Controller
{
    public function __construct(private ProductPresenter $present, private CategoryTree $tree) {}

    /** Everything the page frame needs: settings, category menu. */
    public function bootstrap()
    {
        $t = fn ($c, $f) => ProductPresenter::t($c->i18n, $f, $c->$f);
        $visible = array_flip($this->tree->visibleIds());
        $counts = Product::live()->selectRaw('category_id, count(*) n')->groupBy('category_id')->pluck('n', 'category_id');
        $build = function (?int $parent) use (&$build, $t, $visible, $counts) {
            $out = [];
            foreach ($this->tree->rows() as $c) {
                if ($c->parent_id === $parent && isset($visible[$c->id])) {
                    $kids = $build($c->id);
                    $out[] = ['id' => $c->id, 'slug' => $c->slug, 'name' => $t($c, 'name'), 'description' => $t($c, 'description'), 'material' => $c->material, 'product_count' => (int) ($counts[$c->id] ?? 0) + array_sum(array_column($kids, 'product_count')), 'children' => $kids];
                }
            }

            return $out;
        };
        $s = array_intersect_key(Settings::all(), array_flip(Settings::PUBLIC));

        return ['settings' => $s + ['online_payment' => (bool) config('shop.razorpay.key_secret')], 'categories' => $build(null)];
    }

    private static function shortName(string $n): string
    {
        $w = preg_split('/\s+/u', trim($n));

        return $w[0].(count($w) > 1 ? ' '.mb_substr(end($w), 0, 1).'.' : '');
    }

    private function cards($q, int $n): array
    {
        $u = auth()->user();

        return $q->with(ProductPresenter::WITH)->limit($n)->get()->map(fn ($p) => $this->present->card($p, $u))->all();
    }

    private function base(): Builder
    {
        return Product::live()->where(fn ($q) => $q->where('show_when_out_of_stock', true)->orWhere(fn ($w) => $w->inStock()));
    }

    public function home()
    {
        $in = fn (string $slug) => $this->base()->whereIn('category_id', ($c = \App\Models\Category::where('slug', $slug)->value('id')) ? $this->tree->descendants($c) : []);
        $onOffer = \App\Models\Promotion::where('is_active', true)->where('audience', '!=', 'wholesale')->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get();
        $offerCats = $onOffer->pluck('category_id')->filter()->flatMap(fn ($id) => $this->tree->descendants($id));

        return [
            'banners' => Banner::where('is_active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->orderBy('position')->get()
                ->map(fn ($b) => ['title' => ProductPresenter::t($b->i18n, 'title', $b->title), 'subtitle' => ProductPresenter::t($b->i18n, 'subtitle', $b->subtitle), 'cta' => ProductPresenter::t($b->i18n, 'cta', $b->cta), 'link' => $b->link]),
            // Best sellers appear only once there are real sales; before that the shop's own featured picks are shown under their own name.
            'best_sellers' => $this->cards($this->base()->where('sales_count', '>', 0)->orderByDesc('sales_count'), 8),
            'featured' => $this->cards($this->base()->where('is_featured', true)->orderByDesc('published_at'), 8),
            'new_arrivals' => $this->cards($this->base()->orderByDesc('published_at')->orderByDesc('id'), 4),
            'offers' => $this->cards($this->base()->where(fn ($q) => $q->whereIn('category_id', $offerCats)->orWhereIn('id', $onOffer->pluck('product_id')->filter())), 4),
            'plywood' => $this->cards($in('plywood')->orderByDesc('is_featured'), 4), 'laminates' => $this->cards($in('laminates')->orderByDesc('is_featured'), 6), 'hardware' => $this->cards($in('hardware')->orderByDesc('is_featured'), 4),
            'brands' => Brand::where('is_visible', true)->where('is_featured', true)->orderBy('name')->get(['name', 'slug', 'description']),
            'reviews' => \App\Models\Review::with('user:id,name', 'product:id,name,slug')->where('status', 'approved')->where('rating', '>=', 4)->whereNotNull('body')->latest()->limit(3)->get()
                ->map(fn ($r) => ['rating' => $r->rating, 'body' => $r->body, 'name' => self::shortName($r->user->name), 'product' => $r->product->name, 'verified' => $r->is_verified_purchase]),
        ];
    }

    private function search(Builder $q, string $term): void
    {
        foreach (array_slice(explode(' ', SearchIndex::normalise($term)), 0, 8) as $w) {
            $q->where('search_text', 'ilike', '%'.addcslashes($w, '%_\\').'%');
        }
    }

    public function index(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'category' => 'nullable|string|max:140', 'brand' => 'nullable|string|max:500', 'min' => ['nullable', ...self::dec()], 'max' => ['nullable', ...self::dec()], 'in_stock' => 'nullable|boolean',
            'rating' => 'nullable|integer|between:1,5', 'attr' => 'nullable|array|max:12', 'attr.*' => 'string|max:400', 'sort' => 'nullable|in:relevance,popular,price_asc,price_desc,newest', 'page' => 'nullable|integer|min:1', 'per_page' => 'nullable|integer|between:1,48']);
        $q = $this->base();
        $category = null;
        if (! empty($d['category'])) {
            $category = collect($this->tree->rows())->firstWhere('slug', $d['category']);
            abort_unless($category && in_array($category->id, $this->tree->visibleIds(), true), 404);
            $q->whereIn('category_id', $this->tree->descendants($category->id));
        }
        $term = trim($d['q'] ?? '');
        $fuzzy = false;
        if ($term !== '') {
            $exact = clone $q;
            $this->search($exact, $term);
            if ($exact->exists()) {
                $q = $exact;
            } else { // spelling slips: "plywod"
                $q->whereRaw('word_similarity(?, search_text) > 0.45', [SearchIndex::normalise($term)]);
                $fuzzy = true;
            }
            if (($d['page'] ?? 1) == 1 && mb_strlen($term) >= 3) {
                DB::table('search_logs')->insert(['term' => mb_strtolower($term), 'results' => (clone $q)->count(), 'created_at' => now()]);
            }
        }
        $facets = $this->facets(clone $q);

        if (! empty($d['brand'])) {
            $q->whereHas('brand', fn ($b) => $b->whereIn('slug', explode(',', $d['brand'])));
        }
        foreach ($d['attr'] ?? [] as $code => $values) {
            $values = explode('|', $values);
            $q->where(fn ($w) => $w->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereHas('attributeValues', fn ($a) => $a->whereIn('value', $values)->whereRelation('attribute', 'code', $code)))
                ->orWhereHas('attributeValues', fn ($a) => $a->whereIn('value', $values)->whereRelation('attribute', 'code', $code)));
        }
        if (isset($d['min']) || isset($d['max'])) {
            $q->whereHas('variants', fn ($v) => $v->where('is_active', true)->when(isset($d['min']), fn ($x) => $x->where('price', '>=', $d['min']))->when(isset($d['max']), fn ($x) => $x->where('price', '<=', $d['max'])));
        }
        if (! empty($d['in_stock'])) {
            $q->inStock();
        }
        if (! empty($d['rating'])) {
            $q->where('rating_avg', '>=', $d['rating']);
        }
        match ($d['sort'] ?? ($term !== '' ? 'relevance' : 'popular')) {
            'price_asc' => $q->orderBy('min_price'), 'price_desc' => $q->orderByDesc('min_price'), 'newest' => $q->orderByDesc('published_at'),
            'relevance' => $q->orderByRaw('similarity(lower(name), ?) DESC', [mb_strtolower($term)])->orderByDesc('sales_count'), default => $q->orderByDesc('sales_count')->orderByDesc('is_featured'),
        };
        $u = $r->user();
        $page = $q->orderBy('id')->with(ProductPresenter::WITH)->paginate($d['per_page'] ?? 24);

        return $this->page($page, fn ($p) => $this->present->card($p, $u)) + ['facets' => $facets, 'fuzzy' => $fuzzy, 'category' => $category ? ['name' => ProductPresenter::t($category->i18n, 'name', $category->name), 'slug' => $category->slug, 'material' => $category->material,
            'description' => ProductPresenter::t($category->i18n, 'description', $category->description), 'breadcrumbs' => array_reverse(array_map(fn ($id) => ['name' => ProductPresenter::t($this->tree->rows()[$id]->i18n, 'name', $this->tree->rows()[$id]->name), 'slug' => $this->tree->rows()[$id]->slug], $this->tree->ancestors($category->id)))] : null];
    }

    private function facets(Builder $q): array
    {
        $ids = $q->reorder()->pluck('products.id');
        $rows = DB::table('variant_attribute_values as a')->join('product_variants as v', 'v.id', '=', 'a.variant_id')->where('v.is_active', true)->whereNull('v.deleted_at')->whereIn('v.product_id', $ids)->select('a.attribute_id', 'a.value', 'v.product_id')
            ->union(DB::table('product_attribute_values')->whereIn('product_id', $ids)->select('attribute_id', 'value', 'product_id'));
        $counts = DB::query()->fromSub($rows, 'x')->selectRaw('attribute_id, value, count(distinct product_id) n')->groupBy('attribute_id', 'value')->get()->groupBy('attribute_id');
        $attrs = [];
        foreach (Attribute::where('is_filterable', true)->whereIn('id', $counts->keys())->orderBy('position')->get() as $a) {
            $vals = $counts[$a->id]->map(fn ($c) => ['value' => $c->value, 'count' => $c->n])->sortBy('value', SORT_NATURAL)->values();
            $attrs[] = ['code' => $a->code, 'name' => ProductPresenter::t($a->i18n, 'name', $a->name), 'unit' => $a->unit, 'values' => $vals];
        }
        $price = DB::table('product_variants')->whereIn('product_id', $ids)->where('is_active', true)->whereNull('deleted_at')->selectRaw('min(price) lo, max(price) hi')->first();

        return ['brands' => Brand::join('products', 'products.brand_id', '=', 'brands.id')->whereIn('products.id', $ids)->groupBy('brands.id')->orderBy('brands.name')->selectRaw('brands.name, brands.slug, count(*) count')->get(), 'attributes' => $attrs, 'price' => $price];
    }

    public function suggest(Request $r)
    {
        $term = trim($r->validate(['q' => 'nullable|string|max:100'])['q'] ?? '');
        if ($term === '') {
            $popular = Cache::remember('popular_searches', 900, fn () => DB::table('search_logs')->where('results', '>', 0)->where('created_at', '>', now()->subDays(30))->selectRaw('term, count(*) n')->groupBy('term')->orderByDesc('n')->limit(6)->pluck('term')->all());

            return ['popular' => $popular, 'products' => [], 'categories' => []];
        }
        $q = $this->base();
        $this->search($q, $term);
        if (! $q->exists()) {
            $q = $this->base()->whereRaw('word_similarity(?, search_text) > 0.45', [SearchIndex::normalise($term)]);
        }
        $visible = array_flip($this->tree->visibleIds());

        return ['popular' => [], 'products' => array_map(fn ($c) => array_intersect_key($c, array_flip(['slug', 'name', 'brand', 'art', 'image', 'price', 'base_unit'])), $this->cards($q->orderByDesc('sales_count'), 6)),
            'categories' => collect($this->tree->rows())->filter(fn ($c) => isset($visible[$c->id]) && mb_stripos($c->name.' '.json_encode($c->i18n, JSON_UNESCAPED_UNICODE), $term) !== false)->take(4)->map(fn ($c) => ['name' => ProductPresenter::t($c->i18n, 'name', $c->name), 'slug' => $c->slug])->values()];
    }

    public function show(string $slug)
    {
        $p = Product::live()->where('slug', $slug)->with(ProductPresenter::WITH)->firstOrFail();
        $u = auth()->user();
        // Real co-purchases first; if there are not enough yet, the complementary categories below fill in.
        $together = DB::table('order_items as a')->join('product_variants as va', 'va.id', '=', 'a.variant_id')->join('order_items as b', 'b.order_id', '=', 'a.order_id')->join('product_variants as vb', 'vb.id', '=', 'b.variant_id')
            ->where('va.product_id', $p->id)->where('vb.product_id', '!=', $p->id)->selectRaw('vb.product_id, count(distinct a.order_id) n')->groupBy('vb.product_id')->havingRaw('count(distinct a.order_id) >= 2')->orderByDesc('n')->limit(4)->pluck('product_id');
        $root = $this->tree->rows()[last($this->tree->ancestors($p->category_id))];
        $goes = ['plywood' => ['adhesives-accessories', 'nails-fasteners', 'laminates'], 'laminates' => ['adhesives-accessories', 'plywood'], 'hardware' => ['nails-fasteners', 'hardware'], 'adhesives-accessories' => ['laminates', 'plywood'], 'nails-fasteners' => ['hardware', 'plywood'], 'rods-profiles' => ['nails-fasteners', 'hardware']][$root->slug] ?? [];
        $goesIds = collect($this->tree->rows())->whereIn('slug', $goes)->flatMap(fn ($c) => $this->tree->descendants($c->id));

        return ['product' => $this->present->detail($p, $u),
            'bought_together' => $together->isEmpty() ? [] : $this->cards($this->base()->whereIn('id', $together), 4),
            'complementary' => $this->cards($this->base()->inStock()->whereIn('category_id', $goesIds)->where('id', '!=', $p->id)->orderByDesc('is_featured')->orderByDesc('sales_count'), 4),
            'similar' => $this->cards($this->base()->whereIn('category_id', $this->tree->descendants($root->id))->where('id', '!=', $p->id)->orderByRaw('(category_id = ?) DESC', [$p->category_id])->orderByDesc('sales_count'), 4),
            'reviews' => $p->reviews()->with('user:id,name')->where('status', 'approved')->latest()->limit(20)->get()->map(fn ($r) => ['rating' => $r->rating, 'title' => $r->title, 'body' => $r->body, 'name' => self::shortName($r->user->name), 'verified' => $r->is_verified_purchase, 'date' => $r->created_at->toDateString()])];
    }

    /** Cards by id, for "recently viewed", which lives in the visitor's own browser. */
    public function byIds(Request $r)
    {
        $ids = array_slice(array_map('intval', explode(',', (string) $r->query('ids'))), 0, 12);
        $cards = collect($this->cards($this->base()->whereIn('id', $ids), 12))->keyBy('id');

        return ['data' => collect($ids)->map(fn ($i) => $cards[$i] ?? null)->filter()->values()];
    }

    public function sitemap()
    {
        return ['products' => Product::live()->get(['slug', 'updated_at'])->map(fn ($p) => ['slug' => $p->slug, 'updated_at' => $p->updated_at->toIso8601String()]), 'categories' => collect($this->tree->rows())->only($this->tree->visibleIds())->pluck('slug')->values()];
    }

    public function delivery(Request $r, \App\Domain\Cart\CartService $c)
    {
        $d = $c->delivery(0, $r->validate(['pincode' => ['required', 'regex:/^[1-9]\d{5}$/']])['pincode'], 'delivery');

        return ['serviceable' => $d['serviceable'], 'charge' => $d['charge'] === null ? null : \App\Support\Num::money($d['charge']), 'free_above' => $d['free_above'] ?? null, 'days' => $d['days'] ?? null, 'cod_allowed' => $d['cod_allowed'] ?? false];
    }
}
