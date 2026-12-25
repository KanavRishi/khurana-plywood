<?php

namespace Tests;

use App\Domain\Inventory\InventoryService;
use App\Models;
use App\Support\Gstin;
use App\Support\Num;
use App\Support\Settings;
use Database\Seeders\FoundationSeeder;
use Illuminate\Foundation\Testing\TestCase as Base;
use Illuminate\Support\Str;

abstract class TestCase extends Base
{
    /** Behaves like a browser: keeps the guest-cart cookie between requests. */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $jar = $this->guestCart ? $this->prepareGuestCookie() : [];
        $res = parent::call($method, $uri, $parameters, $cookies + $jar, $files, $server, $content);
        if ($c = $res->getCookie(\App\Domain\Cart\CartService::COOKIE)) {
            $this->guestCart = $c->getValue();
        }

        return $res;
    }

    private ?string $guestCart = null;

    private function prepareGuestCookie(): array
    {
        $k = \App\Domain\Cart\CartService::COOKIE;

        return [$k => encrypt(\Illuminate\Cookie\CookieValuePrefix::create($k, app('encrypter')->getKey()).$this->guestCart, false)];
    }

    protected function foundation(): void
    {
        $this->seed(FoundationSeeder::class);
        Settings::put(['legal_name' => 'Test Traders', 'state' => 'Punjab', 'gstin' => '03AAAAA0000A1Z'.Gstin::checkChar('03AAAAA0000A1Z')]);
        Models\DeliveryZone::create(['name' => 'All', 'pincode_prefix' => '', 'charge' => '500', 'free_above' => '50000']);
    }

    protected function variant(array $v = [], array $p = [], string $stock = '10'): Models\ProductVariant
    {
        $n = Str::lower(Str::random(6));
        $product = Models\Product::create($p + ['category_id' => Models\Category::where('slug', 'marine-plywood')->value('id'), 'name' => "Ply $n", 'slug' => "ply-$n", 'status' => 'published', 'published_at' => now()->subDay(), 'base_unit' => 'sheet', 'hsn_code' => '4412', 'gst_rate' => 18]);
        $x = $product->variants()->create($v + ['sku' => strtoupper($n), 'label' => '18 mm', 'mrp' => 1500, 'price' => 1180, 'wholesale_price' => 1000, 'wholesale_moq' => 5, 'cost_price' => 700]);
        \App\Domain\Catalogue\SearchIndex::rebuild($product);
        if ((float) $stock > 0) {
            app(InventoryService::class)->change($x->id, $this->loc(), Num::milli($stock), 'opening', 'test');
        }

        return $x->refresh();
    }

    protected function loc(): int { return Models\InventoryLocation::where('is_default', true)->value('id'); }

    protected function customer(array $business = []): Models\User
    {
        $u = Models\User::create(['name' => 'Test Buyer', 'email' => Str::random(8).'@example.test', 'phone' => '9876543210', 'password' => 'secret-123', 'email_verified_at' => now()])->refresh();
        if ($business) {
            $u->business()->create($business + ['legal_name' => 'Dealer', 'gstin' => '03AAAAA0000A1Z5', 'status' => 'approved']);
        }

        return $u;
    }

    protected function staff(string $role = 'super-admin'): Models\User
    {
        $u = Models\User::create(['name' => 'Staff', 'email' => Str::random(8).'@example.test', 'password' => 'secret-123', 'is_staff' => true, 'email_verified_at' => now()])->refresh();
        $u->roles()->attach(Models\Role::where('slug', $role)->value('id'));

        return $u;
    }

    protected function address(string $state = 'Punjab'): array { return ['name' => 'Test Buyer', 'phone' => '9876543210', 'line1' => '1 Test Road', 'city' => 'Testpur', 'state' => $state, 'pincode' => '140001']; }

    protected function addToCart(Models\ProductVariant $v, string $qty = '1', ?string $unit = null) { return $this->postJson('/api/v1/cart/items', ['variant_id' => $v->id, 'quantity' => $qty, 'unit' => $unit]); }

    protected function checkout(string $total, string $method = 'cod', array $more = [])
    {
        return $this->postJson('/api/v1/orders', $more + ['idempotency_key' => (string) Str::uuid(), 'fulfilment' => 'delivery', 'payment_method' => $method, 'shipping_address' => $this->address(), 'customer_name' => 'Test Buyer', 'email' => 'buyer@example.test', 'phone' => '9876543210', 'expected_total' => $total]);
    }

    protected function stock(Models\ProductVariant $v): array
    {
        $s = Models\Inventory::where('variant_id', $v->id)->first();

        return [(float) $s->on_hand, (float) $s->reserved, (float) $s->damaged];
    }
}
