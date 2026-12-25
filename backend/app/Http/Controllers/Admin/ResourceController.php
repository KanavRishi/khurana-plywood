<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models;
use App\Support\BusinessException;
use App\Support\Gstin;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Plain list / create / edit / delete screens share this controller. Anything with real business rules has its own. */
class ResourceController extends Controller
{
    private function def(string $r, ?int $id = null): array
    {
        $when = ['starts_at' => 'nullable|date', 'ends_at' => 'nullable|date|after:starts_at'];
        $target = ['category_id' => 'nullable|exists:categories,id', 'product_id' => 'nullable|exists:products,id'];
        $phone = ['nullable', 'regex:/^(\+?91)?[6-9]\d{9}$/'];

        return match ($r) {
            'brands' => ['model' => Models\Brand::class, 'perm' => 'catalogue.manage', 'search' => ['name'], 'slug' => 'name', 'rules' => ['name' => ['required', 'string', 'max:120', Rule::unique('brands')->ignore($id)], 'description' => 'nullable|string|max:1000', 'is_featured' => 'boolean', 'is_visible' => 'boolean'], 'count' => 'products'],
            'attributes' => ['model' => Models\Attribute::class, 'perm' => 'catalogue.manage', 'search' => ['name', 'code'], 'order' => 'position', 'sync' => 'categories', 'rules' => ['name' => 'required|string|max:80', 'code' => ['required', 'regex:/^[a-z][a-z0-9_]*$/', 'max:60', Rule::unique('attributes')->ignore($id)], 'i18n' => 'nullable|array', 'type' => 'required|in:text,number', 'unit' => 'nullable|string|max:20', 'is_variant' => 'boolean', 'is_filterable' => 'boolean', 'position' => 'integer|min:0', 'categories' => 'array', 'categories.*' => 'exists:categories,id']],
            'coupons' => ['model' => Models\Coupon::class, 'perm' => 'promotions.manage', 'search' => ['code', 'description'], 'rules' => $when + $target + ['code' => ['required', 'regex:/^[A-Za-z0-9_-]{3,40}$/', Rule::unique('coupons')->ignore($id)], 'description' => 'nullable|string|max:200', 'type' => 'required|in:percent,fixed', 'value' => ['required', ...self::dec(2, true), ...(request('type') === 'percent' ? ['lte:100'] : [])], 'max_discount' => ['nullable', ...self::dec()], 'min_cart_value' => ['nullable', ...self::dec()], 'audience' => 'required|in:all,retail,wholesale', 'user_id' => 'nullable|exists:users,id', 'usage_limit' => 'nullable|integer|min:1', 'per_customer_limit' => 'nullable|integer|min:1', 'is_active' => 'boolean'], 'upper' => 'code', 'defaults' => ['min_cart_value' => '0']],
            'promotions' => ['model' => Models\Promotion::class, 'perm' => 'promotions.manage', 'search' => ['name'], 'rules' => $when + $target + ['name' => 'required|string|max:120', 'type' => 'required|in:percent,fixed', 'value' => ['required', ...self::dec(2, true), ...(request('type') === 'percent' ? ['lte:100'] : [])], 'audience' => 'required|in:all,retail,wholesale', 'is_active' => 'boolean']],
            'price-tiers' => ['model' => Models\PriceTier::class, 'perm' => 'prices.manage', 'search' => [], 'with' => ['category:id,name', 'product:id,name'], 'rules' => $target + ['audience' => 'required|in:all,retail,wholesale', 'min_quantity' => ['required', ...self::dec(3, true)], 'percent_off' => ['required', ...self::dec(2, true), 'lte:90']]],
            'banners' => ['model' => Models\Banner::class, 'perm' => 'content.manage', 'search' => ['title'], 'order' => 'position', 'rules' => $when + ['title' => 'required|string|max:120', 'subtitle' => 'nullable|string|max:240', 'i18n' => 'nullable|array', 'cta' => 'nullable|string|max:40', 'link' => ['nullable', 'regex:#^/(?!/)#', 'max:200'], 'position' => 'integer|min:0', 'is_active' => 'boolean']],
            'suppliers' => ['model' => Models\Supplier::class, 'perm' => 'purchases.manage', 'search' => ['name', 'phone', 'gstin'], 'rules' => ['name' => 'required|string|max:160', 'contact_person' => 'nullable|string|max:120', 'phone' => $phone, 'email' => 'nullable|email', 'gstin' => ['nullable', self::gstinRule()], 'address' => 'nullable|string|max:500', 'payment_days' => 'integer|between:0,365', 'notes' => 'nullable|string|max:2000', 'is_active' => 'boolean']],
            'locations' => ['model' => Models\InventoryLocation::class, 'perm' => 'settings.manage', 'read' => 'inventory.view', 'search' => ['name'], 'order' => 'id', 'rules' => ['name' => 'required|string|max:120', 'code' => ['required', 'alpha_dash', 'max:20', Rule::unique('inventory_locations')->ignore($id)], 'address' => 'nullable|string|max:255', 'is_active' => 'boolean']],
            'delivery-zones' => ['model' => Models\DeliveryZone::class, 'perm' => 'settings.manage', 'search' => ['name'], 'rules' => ['name' => 'required|string|max:80', 'pincode_prefix' => ['nullable', 'regex:/^\d{0,6}$/', Rule::unique('delivery_zones')->ignore($id)], 'charge' => ['required', ...self::dec()], 'free_above' => ['nullable', ...self::dec()], 'days_min' => 'required|integer|between:0,60', 'days_max' => 'required|integer|gte:days_min|max:90', 'cod_allowed' => 'boolean', 'is_active' => 'boolean'], 'defaults' => ['pincode_prefix' => '']],
            'price-lists' => ['model' => Models\PriceList::class, 'perm' => 'prices.manage', 'read' => 'business.approve', 'search' => ['name'], 'count' => 'items', 'rules' => ['name' => ['required', 'string', 'max:120', Rule::unique('price_lists')->ignore($id)], 'description' => 'nullable|string|max:240', 'is_active' => 'boolean']],
            default => abort(404),
        };
    }

    private function can(array $d, bool $write = true): void
    {
        $u = request()->user();
        abort_unless($u->allows($d['perm']) || (! $write && isset($d['read']) && $u->allows($d['read'])), 403, 'Your role does not allow this.');
    }

    public function index(Request $r, string $resource)
    {
        $this->can($d = $this->def($resource), false);
        $q = $d['model']::query()->with(array_merge($d['with'] ?? [], isset($d['sync']) ? [$d['sync'].':id'] : []));
        if (isset($d['count'])) {
            $q->withCount($d['count']);
        }
        if (($s = trim((string) $r->query('q'))) !== '' && $d['search']) {
            $q->where(fn ($w) => array_map(fn ($c) => $w->orWhere($c, 'ilike', '%'.addcslashes($s, '%_\\').'%'), $d['search']));
        }
        isset($d['order']) ? $q->orderBy($d['order']) : $q->latest('id');

        return $this->page($q->paginate(min(200, (int) $r->query('per_page', 25))), fn ($m) => $m->toArray() + (isset($d['sync']) ? [$d['sync'].'_ids' => $m->{$d['sync']}->pluck('id')] : []));
    }

    public function save(Request $r, string $resource, ?int $id = null)
    {
        $this->can($d = $this->def($resource, $id));
        $data = $r->validate($d['rules']);
        foreach ($d['defaults'] ?? [] as $k => $v) {
            $data[$k] ??= $v;
        }
        if (isset($d['upper'])) {
            $data[$d['upper']] = strtoupper($data[$d['upper']]);
        }
        if (isset($data['gstin'])) {
            $data['gstin'] = strtoupper($data['gstin']);
        }
        if (array_key_exists('i18n', $data)) {
            $data['i18n'] = CatalogueAdminController::cleanI18n($data['i18n']);
        }
        $sync = isset($d['sync']) ? ($data[$d['sync']] ?? null) : null;
        unset($data[$d['sync'] ?? '']);
        $m = $id ? $d['model']::findOrFail($id) : new $d['model'];
        if (! $id && isset($d['slug'])) {
            $data['slug'] = CatalogueAdminController::uniqueSlug($d['model'], $data[$d['slug']]);
        }
        $m->fill($data)->save();
        if ($sync !== null) {
            $m->{$d['sync']}()->sync($sync);
        }

        return response()->json(['data' => $m->refresh()], $id ? 200 : 201);
    }

    public function destroy(string $resource, int $id)
    {
        $this->can($d = $this->def($resource));
        try {
            \DB::transaction(fn () => $d['model']::findOrFail($id)->delete());
        } catch (QueryException) {
            throw new BusinessException('This is in use, so it cannot be deleted. Switch it off instead.', 'in_use', 409);
        }

        return ['ok' => true];
    }
}
