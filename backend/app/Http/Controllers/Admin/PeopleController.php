<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Orders\CheckoutService;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Review;
use App\Models\Role;
use App\Models\SupportRequest;
use App\Models\User;
use App\Support\BusinessException;
use App\Support\Num;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class PeopleController extends Controller
{
    // ---- customers ----

    public function customers(Request $r)
    {
        $d = $r->validate(['q' => 'nullable|string|max:100', 'segment' => 'nullable|in:retail,wholesale,pending,repeat,inactive,blocked']);
        $spend = DB::table('sales_lines')->whereNotNull('user_id')->groupBy('user_id')->selectRaw('user_id, sum(gross) spent, count(distinct order_id) orders, max(sold_at) last_order');
        $q = User::where('is_staff', false)->with('business:id,user_id,legal_name,gstin,status')->leftJoinSub($spend, 's', 's.user_id', '=', 'users.id')->selectRaw('users.*, coalesce(s.spent,0) spent, coalesce(s.orders,0) order_count, s.last_order');
        if ($s = trim($d['q'] ?? '')) {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => $w->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->orWhere('phone', 'like', $like)->orWhereHas('business', fn ($b) => $b->where('legal_name', 'ilike', $like)->orWhere('gstin', 'ilike', $like)));
        }
        match ($d['segment'] ?? null) {
            'wholesale' => $q->whereRelation('business', 'status', 'approved'), 'pending' => $q->whereRelation('business', 'status', 'pending'), 'retail' => $q->whereDoesntHave('business', fn ($b) => $b->where('status', 'approved')),
            'repeat' => $q->where('s.orders', '>=', 2), 'inactive' => $q->where('s.last_order', '<', now()->subDays(90)), 'blocked' => $q->where('users.status', 'blocked'), default => null,
        };

        return $this->page($q->latest('users.id')->paginate(25), fn ($u) => $u->only('id', 'name', 'email', 'phone', 'status', 'spent', 'order_count') + ['business' => $u->business?->only('legal_name', 'gstin', 'status'), 'joined' => $u->created_at->toDateString(), 'last_order' => $u->last_order]);
    }

    public function customer(int $id)
    {
        $u = User::where('is_staff', false)->with('business.priceList:id,name', 'addresses')->findOrFail($id);
        $s = DB::table('sales_lines')->where('user_id', $id)->selectRaw('coalesce(sum(gross),0) spent, count(distinct order_id) orders, max(sold_at) last_order')->first();

        return ['data' => $u->only('id', 'name', 'email', 'phone', 'status', 'staff_note', 'discount_percent', 'marketing_consent') + ['verified' => (bool) $u->email_verified_at, 'joined' => $u->created_at->toDateString(), 'business' => $u->business, 'addresses' => $u->addresses, 'stats' => $s, 'credit_used' => Num::money(CheckoutService::outstanding($id)),
            'top_items' => DB::table('sales_lines')->where('user_id', $id)->groupBy('sku', 'product_name', 'variant_label')->selectRaw('sku, product_name, variant_label, sum(quantity) quantity, sum(gross) spent')->orderByDesc('spent')->limit(8)->get()]];
    }

    public function updateCustomer(Request $r, int $id)
    {
        $d = $r->validate(['status' => 'required|in:active,blocked', 'staff_note' => 'nullable|string|max:3000', 'discount_percent' => ['nullable', ...self::dec(), 'lte:50']]);
        $d['discount_percent'] ??= 0;
        $u = User::where('is_staff', false)->findOrFail($id);
        if (Num::paise($d['discount_percent']) !== Num::paise($u->discount_percent) && ! $r->user()->allows('prices.manage')) {
            throw new BusinessException('Your role does not allow changing prices.', 'forbidden', 403);
        }
        $u->update($d);

        return $this->customer($id);
    }

    public function reviewBusiness(Request $r, int $id)
    {
        $d = $r->validate(['status' => 'required|in:approved,rejected,suspended,pending', 'status_note' => 'nullable|required_if:status,rejected|string|max:300', 'price_list_id' => 'nullable|exists:price_lists,id', 'credit_limit' => ['nullable', ...self::dec()], 'credit_days' => 'nullable|integer|between:0,180']);
        $b = User::findOrFail($id)->business ?? abort(404);
        $b->update(['credit_limit' => $d['credit_limit'] ?? 0, 'credit_days' => $d['credit_days'] ?? 0, 'price_list_id' => $d['price_list_id'] ?? null, 'status_note' => $d['status_note'] ?? null, 'status' => $d['status'], 'reviewed_at' => now(), 'reviewed_by' => $r->user()->id]);

        return $this->customer($id);
    }

    // ---- quotations ----

    public function quotes(Request $r)
    {
        return $this->page(Quotation::withCount('items')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(25), fn ($q) => $q->only('id', 'number', 'status', 'customer_name', 'business_name', 'phone', 'grand_total', 'items_count') + ['at' => $q->created_at->toIso8601String(), 'valid_until' => $q->valid_until?->toDateString()]);
    }

    public function quote(int $id)
    {
        $q = Quotation::with('items.variant.product:id,name', 'items.variant.stock', 'order:id,number')->findOrFail($id);
        $prefix = $q->user?->locale && $q->user->locale !== 'en' ? '/'.$q->user->locale : '';

        return ['data' => $q->only('id', 'number', 'status', 'customer_name', 'email', 'phone', 'business_name', 'pincode', 'message', 'attachment_name', 'staff_reply', 'delivery_charge', 'grand_total') + ['at' => $q->created_at->toIso8601String(), 'valid_until' => $q->valid_until?->toDateString(), 'link' => config('shop.frontend_url')."$prefix/quote/$q->access_token", 'order' => $q->order?->only('id', 'number'),
            'items' => $q->items->map(fn ($i) => $i->only('variant_id', 'description', 'dimensions', 'unit', 'unit_price', 'gst_rate') + ['quantity' => Num::plain($i->quantity), 'sku' => $i->variant?->sku, 'retail' => $i->variant?->price, 'available' => $i->variant ? Num::plain(Num::qty($i->variant->availableMilli())) : null])]];
    }

    public function sendQuote(Request $r, int $id)
    {
        $d = $r->validate(['staff_reply' => 'nullable|string|max:3000', 'valid_until' => 'required|date|after_or_equal:today', 'delivery_charge' => ['nullable', ...self::dec()], 'items' => 'required|array|min:1|max:100', 'items.*.variant_id' => 'nullable|exists:product_variants,id', 'items.*.description' => 'required|string|max:300', 'items.*.dimensions' => 'nullable|string|max:120',
            'items.*.quantity' => ['required', ...self::dec(3, true)], 'items.*.unit' => ['required', Rule::in(config('shop.units'))], 'items.*.unit_price' => ['required', ...self::dec(2, true)], 'items.*.gst_rate' => ['required', ...self::dec(), 'lte:40']]);
        DB::transaction(function () use ($d, $id, $r) {
            $q = Quotation::lockForUpdate()->findOrFail($id);
            in_array($q->status, ['requested', 'quoted', 'declined'], true) || throw new BusinessException('This quotation has already become an order.');
            $total = Num::paise($d['delivery_charge'] ?? 0);
            $q->items()->delete();
            foreach ($d['items'] as $i) {
                $q->items()->create(array_intersect_key($i, array_flip(['variant_id', 'description', 'dimensions', 'quantity', 'unit', 'unit_price', 'gst_rate'])));
                $total += Num::mulDiv(Num::paise($i['unit_price']), Num::milli($i['quantity']), 1000);
            }
            $q->update(['status' => 'quoted', 'staff_reply' => $d['staff_reply'] ?? null, 'valid_until' => $d['valid_until'], 'delivery_charge' => $d['delivery_charge'] ?? 0, 'grand_total' => Num::money($total), 'quoted_by' => $r->user()->id]);
        });

        return $this->quote($id);
    }

    public function quoteFile(int $id)
    {
        $q = Quotation::findOrFail($id);
        abort_unless($q->attachment_path && Storage::disk('local')->exists($q->attachment_path), 404);

        return Storage::disk('local')->download($q->attachment_path, $q->attachment_name); // always a download, never opened inline
    }

    // ---- reviews and support ----

    public function reviews(Request $r) { return $this->page(Review::with('user:id,name', 'product:id,name,slug')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(25)); }

    public function moderate(Request $r, int $id)
    {
        $v = Review::findOrFail($id);
        $v->update($r->validate(['status' => 'required|in:approved,rejected']));
        $s = Review::where('product_id', $v->product_id)->where('status', 'approved')->selectRaw('count(*) n, coalesce(avg(rating),0) a')->first();
        $v->product()->withTrashed()->first()->updateQuietly(['rating_count' => $s->n, 'rating_avg' => round((float) $s->a, 2)]);

        return ['ok' => true];
    }

    public function support(Request $r) { return $this->page(SupportRequest::with('user:id,name')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->latest('id')->paginate(25)); }

    public function answer(Request $r, int $id)
    {
        SupportRequest::findOrFail($id)->update($r->validate(['reply' => 'nullable|string|max:3000', 'status' => 'required|in:open,answered,closed']));

        return ['ok' => true];
    }

    // ---- staff, roles, settings, audit ----

    public function staff() { return ['data' => User::where('is_staff', true)->with('roles:id,name,slug')->orderBy('name')->get()->map(fn ($u) => $u->only('id', 'name', 'email', 'phone', 'status') + ['roles' => $u->roles->map->only('id', 'name')])]; }

    public function saveStaff(Request $r, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => ['required', 'email', Rule::unique('users')->ignore($id)], 'phone' => 'nullable|string|max:20', 'password' => [$id ? 'nullable' : 'required', Password::min(10)->letters()->numbers()], 'status' => 'required|in:active,blocked', 'role_ids' => 'required|array|min:1', 'role_ids.*' => 'exists:roles,id']);
        DB::transaction(function () use ($d, $id, $r) {
            $roles = $d['role_ids'];
            // Nobody may hand out, or change someone who holds, more power than they have themselves.
            $mine = $r->user()->permissionSlugs();
            $wants = DB::table('permission_role')->join('permissions', 'permissions.id', '=', 'permission_id')->whereIn('role_id', $roles)->pluck('slug')->all();
            $holds = $id ? User::where('is_staff', true)->findOrFail($id)->forceFill(['status' => 'active'])->permissionSlugs() : [];
            if (array_diff([...$wants, ...$holds], $mine)) {
                throw new BusinessException('That role can do things your own role cannot, so you cannot give or edit it.', 'forbidden', 403);
            }
            unset($d['role_ids']);
            if (empty($d['password'])) {
                unset($d['password']);
            }
            $d['email'] = strtolower($d['email']);
            $u = $id ? User::findOrFail($id) : new User(['is_staff' => true, 'email_verified_at' => now()]);
            $u->fill($d)->save();
            $old = $u->roles()->pluck('roles.id')->all();
            $u->roles()->sync($roles);
            AuditLog::create(['user_id' => $r->user()->id, 'action' => 'staff.roles', 'subject_type' => User::class, 'subject_id' => $u->id, 'before' => $old, 'after' => $roles, 'ip' => $r->ip(), 'created_at' => now()]);
            $this->keepAnAdmin();
        });

        return $this->staff();
    }

    private function keepAnAdmin(): void
    {
        $left = User::where('status', 'active')->where('is_staff', true)->whereHas('roles.permissions', fn ($q) => $q->where('slug', 'staff.manage'))->exists();
        $left || throw new BusinessException('At least one active person must be able to manage staff.');
    }

    public function roles() { return ['data' => Role::with('permissions:id,slug')->withCount('users')->orderBy('id')->get()->map(fn ($x) => $x->only('id', 'name', 'slug', 'is_system', 'users_count') + ['permissions' => $x->permissions->pluck('slug')]), 'permissions' => Permission::orderBy('id')->get(['slug', 'name', 'group'])]; }

    public function saveRole(Request $r, ?int $id = null)
    {
        $d = $r->validate(['name' => 'required|string|max:80', 'permissions' => 'present|array', 'permissions.*' => 'exists:permissions,slug']);
        $x = $id ? Role::findOrFail($id) : new Role(['slug' => Str::slug($d['name']).'-'.Str::lower(Str::random(4))]);
        if ($x->slug === 'super-admin') {
            throw new BusinessException('Super Admin always has every permission.');
        }
        if (array_diff([...$d['permissions'], ...($id ? $x->permissions()->pluck('slug')->all() : [])], $r->user()->permissionSlugs())) {
            throw new BusinessException('You can only change permissions that you have yourself.', 'forbidden', 403);
        }
        DB::transaction(function () use ($x, $d, $r) {
            $old = $x->exists ? $x->permissions()->pluck('slug')->all() : [];
            $x->fill(['name' => $d['name']])->save();
            $x->permissions()->sync(Permission::whereIn('slug', $d['permissions'])->pluck('id'));
            AuditLog::create(['user_id' => $r->user()->id, 'action' => 'role.permissions', 'subject_type' => Role::class, 'subject_id' => $x->id, 'before' => $old, 'after' => $d['permissions'], 'ip' => $r->ip(), 'created_at' => now()]);
            $this->keepAnAdmin();
        });

        return $this->roles();
    }

    public function audit(Request $r)
    {
        return $this->page(AuditLog::with('user:id,name')->when($r->query('q'), fn ($q, $s) => $q->where('action', 'ilike', '%'.addcslashes($s, '%_\\').'%'))->when($r->query('user_id'), fn ($q, $s) => $q->where('user_id', $s))->latest('id')->paginate(40), fn ($a) => $a->only('id', 'action', 'subject_id', 'before', 'after', 'ip') + ['subject' => $a->subject_type ? class_basename($a->subject_type) : null, 'user' => $a->user?->name, 'at' => $a->created_at->toIso8601String()]);
    }

    public function settings() { return ['data' => Settings::all(), 'missing' => Settings::missing(), 'integrations' => ['razorpay' => (bool) config('shop.razorpay.key_secret'), 'razorpay_webhook' => (bool) config('shop.razorpay.webhook_secret'), 'razorpay_test' => str_starts_with((string) config('shop.razorpay.key_id'), 'rzp_test'), 'whatsapp' => (bool) config('shop.whatsapp.token'), 'email' => ! in_array(config('mail.default'), ['log', 'array'], true)]]; }

    public function saveSettings(Request $r)
    {
        $text = 'sometimes|nullable|string|max:500';
        $d = $r->validate(['store_name' => 'sometimes|required|string|max:120', 'legal_name' => $text, 'address' => $text, 'city' => $text, 'state' => ['sometimes', 'nullable', Rule::in(\App\Support\Gstin::STATES)], 'pincode' => ['sometimes', 'nullable', 'regex:/^[1-9]\d{5}$/'], 'phone' => ['sometimes', 'nullable', 'regex:/^[+\d\s-]{8,20}$/'], 'email' => 'sometimes|nullable|email',
            'whatsapp' => ['sometimes', 'nullable', 'regex:/^(\+?91)?[6-9]\d{9}$/'], 'gstin' => ['sometimes', 'nullable', self::gstinRule()], 'opening_hours' => $text, 'map_url' => ['sometimes', 'nullable', 'url:https'], 'cod_enabled' => 'sometimes|boolean', 'cod_limit' => ['sometimes', 'nullable', ...self::dec()], 'bank_transfer_enabled' => 'sometimes|boolean', 'bank_details' => 'sometimes|nullable|string|max:1000',
            'pickup_enabled' => 'sometimes|boolean', 'online_hold_minutes' => 'sometimes|integer|between:10,1440', 'delivery_gst_rate' => ['sometimes', ...self::dec()], 'return_window_days' => 'sometimes|integer|between:0,90', 'announcement' => $text, 'announcement_hi' => $text, 'announcement_pa' => $text]);
        if (isset($d['gstin'], $d['state']) && \App\Support\Gstin::state($d['gstin']) !== $d['state']) {
            throw new BusinessException('The first two digits of the GSTIN belong to '.\App\Support\Gstin::state($d['gstin']).", not $d[state].");
        }
        Settings::put($d);

        return $this->settings();
    }
}
