<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Catalogue\ProductPresenter;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Quotation;
use App\Models\Review;
use App\Models\SupportRequest;
use App\Models\WishlistItem;
use App\Support\BusinessException;
use App\Support\Gstin;
use App\Support\Num;
use App\Support\Sequence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function orders(Request $r)
    {
        return $this->page($r->user()->orders()->withCount('items')->with('items:id,order_id,product_name,variant_label')->latest()->paginate(10), fn ($o) => $o->only('number', 'status', 'payment_status', 'payment_method', 'grand_total', 'paid_total', 'items_count') + ['token' => $o->access_token, 'placed_at' => $o->created_at->toIso8601String(), 'first_item' => trim(($o->items[0]->product_name ?? '').' '.($o->items[0]->variant_label ?? ''))]);
    }

    public function payments(Request $r)
    {
        return ['data' => \App\Models\Payment::with('order:id,number,access_token')->where('status', 'captured')->whereIn('order_id', $r->user()->orders()->select('id'))->latest('captured_at')->limit(100)->get()->map(fn ($p) => ['order' => $p->order->number, 'token' => $p->order->access_token, 'amount' => $p->amount, 'provider' => $p->provider, 'method' => $p->method, 'at' => $p->captured_at->toIso8601String()])];
    }

    public function update(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => ['required', 'regex:/^(\+?91)?[6-9]\d{9}$/'], 'marketing_consent' => 'boolean', 'current_password' => 'required_with:password|nullable|string', 'password' => ['nullable', Password::min(8)->letters()->numbers()]]);
        $u = $r->user();
        if (! empty($d['password'])) {
            if (! Hash::check($d['current_password'], $u->password)) {
                throw new BusinessException('Your current password is not correct.', 'credentials');
            }
            $u->password = $d['password'];
        }
        $u->fill(['name' => $d['name'], 'phone' => $d['phone'], 'marketing_consent' => $d['marketing_consent'] ?? $u->marketing_consent])->save();

        return ['user' => AuthController::profile($u)];
    }

    public function addresses(Request $r) { return ['data' => $r->user()->addresses()->orderByDesc('is_default')->latest()->get()]; }

    public function saveAddress(Request $r, ?int $id = null)
    {
        $d = $r->validate(self::addressRules('address', true) + ['is_default' => 'boolean', 'label' => 'nullable|string|max:40']);
        $row = $d['address'] + ['is_default' => $d['is_default'] ?? false, 'label' => $d['label'] ?? null];
        if ($row['is_default']) {
            $r->user()->addresses()->update(['is_default' => false]);
        }
        $id ? $r->user()->addresses()->findOrFail($id)->update($row) : $r->user()->addresses()->create($row);

        return $this->addresses($r);
    }

    public function deleteAddress(Request $r, int $id)
    {
        $r->user()->addresses()->findOrFail($id)->delete();

        return $this->addresses($r);
    }

    public function wishlist(Request $r, ProductPresenter $present)
    {
        $ids = WishlistItem::where('user_id', $r->user()->id)->latest()->pluck('product_id');

        return ['data' => Product::live()->whereIn('id', $ids)->with(ProductPresenter::WITH)->get()->sortBy(fn ($p) => $ids->search($p->id))->map(fn ($p) => $present->card($p, $r->user()))->values(), 'ids' => $ids];
    }

    public function toggleWish(Request $r, int $product)
    {
        Product::live()->findOrFail($product);
        $row = WishlistItem::where('user_id', $r->user()->id)->where('product_id', $product)->first();
        $row ? $row->delete() : WishlistItem::insertOrIgnore(['user_id' => $r->user()->id, 'product_id' => $product, 'created_at' => now(), 'updated_at' => now()]);

        return ['ids' => WishlistItem::where('user_id', $r->user()->id)->pluck('product_id')];
    }

    public function applyBusiness(Request $r)
    {
        $d = $r->validate(['legal_name' => 'required|string|max:160', 'trade_name' => 'nullable|string|max:160', 'gstin' => ['required', self::gstinRule()], 'business_type' => 'required|in:retailer,contractor,furniture_maker,interior_designer,builder,other']);
        $u = $r->user();
        if (! $u->email_verified_at) {
            throw new BusinessException('Please verify your email before applying.', 'verify_email');
        }
        $b = $u->business;
        if ($b && in_array($b->status, ['approved', 'suspended'], true)) {
            throw new BusinessException('Your business details are already registered. Please contact us to change them.');
        }
        $d['gstin'] = strtoupper($d['gstin']);
        $u->business()->updateOrCreate([], $d + ['status' => 'pending', 'status_note' => null]);

        return ['user' => AuthController::profile($u->fresh())];
    }

    public function review(Request $r, int $product)
    {
        $d = $r->validate(['rating' => 'required|integer|between:1,5', 'title' => 'nullable|string|max:120', 'body' => 'nullable|string|max:2000']);
        Product::live()->findOrFail($product);
        $bought = Order::where('user_id', $r->user()->id)->whereIn('status', ['delivered', 'returned', 'refunded'])->whereHas('items.variant', fn ($v) => $v->where('product_id', $product))->exists();
        if (! $bought) {
            throw new BusinessException('You can review a product once your order for it has been delivered.', 'not_purchased');
        }
        Review::updateOrCreate(['product_id' => $product, 'user_id' => $r->user()->id], $d + ['is_verified_purchase' => true, 'status' => 'pending']);

        return ['ok' => true];
    }

    public function quotes(Request $r) { return $this->page(Quotation::where('user_id', $r->user()->id)->latest()->paginate(10), fn ($q) => $q->only('number', 'status', 'grand_total') + ['token' => $q->access_token, 'at' => $q->created_at->toIso8601String()]); }

    public function requestQuote(Request $r)
    {
        $d = $r->validate(['customer_name' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190', 'phone' => ['required', 'regex:/^(\+?91)?[6-9]\d{9}$/'], 'business_name' => 'nullable|string|max:160', 'pincode' => ['nullable', 'regex:/^[1-9]\d{5}$/'], 'message' => 'nullable|string|max:3000',
            'items' => 'nullable|array|max:50', 'items.*.variant_id' => 'nullable|integer|exists:product_variants,id', 'items.*.description' => 'required|string|max:300', 'items.*.dimensions' => 'nullable|string|max:120', 'items.*.quantity' => ['required', ...self::dec(3, true)], 'items.*.unit' => 'required|in:'.implode(',', config('shop.units')),
            'attachment' => 'nullable|file|max:10240|mimes:pdf,jpg,jpeg,png,webp,xlsx,csv']);
        if (empty($d['items']) && empty($d['message']) && empty($d['attachment'])) {
            throw new BusinessException('Tell us what you need: add an item, a message or a file.');
        }
        $f = $r->file('attachment');
        $q = Quotation::create(array_diff_key($d, array_flip(['items', 'attachment'])) + ['number' => Sequence::monthly('QT'), 'access_token' => Str::random(48), 'user_id' => $r->user()?->id, 'status' => 'requested',
            'attachment_path' => $f?->store('quotations', 'local'), 'attachment_name' => $f ? mb_substr(basename($f->getClientOriginalName()), 0, 200) : null]);
        foreach ($d['items'] ?? [] as $i) {
            $gst = isset($i['variant_id']) ? \App\Models\ProductVariant::with('product')->find($i['variant_id'])->product->gst_rate : 18;
            $q->items()->create(array_intersect_key($i, array_flip(['variant_id', 'description', 'dimensions', 'quantity', 'unit'])) + ['gst_rate' => $gst]);
        }

        return response()->json(['token' => $q->access_token, 'number' => $q->number], 201);
    }

    public function showQuote(string $token)
    {
        $q = Quotation::with('items', 'order:id,access_token')->where('access_token', $token)->firstOrFail();
        $open = $q->status !== 'requested'; // prices are private until staff send the quotation

        return ['quote' => $q->only('number', 'status', 'customer_name', 'email', 'phone', 'message', 'attachment_name') + ['reply' => $open ? $q->staff_reply : null, 'valid_until' => $q->valid_until?->toDateString(), 'expired' => (bool) $q->valid_until?->endOfDay()->isPast(), 'delivery_charge' => $open ? $q->delivery_charge : null, 'grand_total' => $open ? $q->grand_total : null,
            'order_token' => $q->order?->access_token, 'items' => $q->items->map(fn ($i) => ['description' => $i->description, 'dimensions' => $i->dimensions, 'quantity' => Num::plain($i->quantity), 'unit' => $i->unit, 'unit_price' => $open ? $i->unit_price : null, 'total' => $open && $i->unit_price !== null ? Num::money(Num::mulDiv(Num::paise($i->unit_price), Num::milli($i->quantity), 1000)) : null])]];
    }

    public function declineQuote(string $token)
    {
        Quotation::where('access_token', $token)->where('status', 'quoted')->update(['status' => 'declined']);

        return $this->showQuote($token);
    }

    public function support(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => ['required', 'regex:/^(\+?91)?[6-9]\d{9}$/'], 'email' => 'nullable|email|max:190', 'subject' => 'required|string|max:160', 'message' => 'required|string|max:3000', 'order_number' => 'nullable|string|max:40']);
        $order = ($d['order_number'] ?? null) && $r->user() ? $r->user()->orders()->where('number', $d['order_number'])->value('id') : null;
        unset($d['order_number']);
        SupportRequest::create($d + ['user_id' => $r->user()?->id, 'order_id' => $order]);

        return response()->json(['ok' => true], 201);
    }

    public function supportList(Request $r) { return ['data' => SupportRequest::where('user_id', $r->user()->id)->latest()->limit(50)->get(['id', 'subject', 'message', 'status', 'reply', 'created_at'])]; }

    public function states() { return ['data' => array_values(Gstin::STATES)]; }
}
