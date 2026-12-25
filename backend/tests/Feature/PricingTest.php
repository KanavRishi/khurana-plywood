<?php

namespace Tests\Feature;

use App\Models;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
    }

    private function price(Models\ProductVariant $v, string $qty, ?string $unit = null): array
    {
        $this->app->forgetScopedInstances();
        $this->deleteJson('/api/v1/cart/items/'.($this->getJson('/api/v1/cart')->json('lines.0.id') ?? 0));

        return $this->addToCart($v, $qty, $unit)->assertOk()->json('lines.0');
    }

    public function test_wholesale_prices_only_reach_approved_businesses(): void
    {
        $v = $this->variant();
        $url = "/api/v1/products/{$v->product->slug}";
        foreach ([null, $this->customer(), $this->customer(['status' => 'pending']), $this->customer(['status' => 'suspended'])] as $u) {
            $u ? $this->actingAs($u) : null;
            $r = $this->getJson($url)->assertOk();
            $this->assertNull($r->json('product.variants.0.pricing.wholesale'));
            $this->assertStringNotContainsString('1000.00', $r->getContent());
        }
        $this->actingAs($this->customer(['credit_limit' => 1]));
        $this->assertSame('1000.00', $this->getJson($url)->json('product.variants.0.pricing.wholesale.price'));
    }

    public function test_wholesale_minimum_volume_steps_and_negotiated_price(): void
    {
        $v = $this->variant([], [], '500');
        Models\PriceTier::create(['category_id' => Models\Category::where('slug', 'plywood')->value('id'), 'audience' => 'wholesale', 'min_quantity' => 50, 'percent_off' => 5]);
        $u = $this->customer(['credit_limit' => 1]);
        $this->actingAs($u);
        $this->assertSame(['1180.00', 'retail'], array_values(array_intersect_key($this->price($v, '4'), ['price' => 1, 'source' => 1])));
        $this->assertSame('1000.00', $this->price($v, '5')['price']);
        $this->assertSame('950.00', $this->price($v, '50')['price']);
        $list = Models\PriceList::create(['name' => 'VIP']);
        $list->items()->create(['variant_id' => $v->id, 'price' => 960]);
        $u->business->update(['price_list_id' => $list->id]);
        $this->actingAs($u->fresh());
        $this->assertSame(['960.00', 'negotiated'], [$this->price($v, '5')['price'], $this->price($v, '5')['source']]);
        $this->assertSame('950.00', $this->price($v, '50')['price']); // the volume price is lower, so it wins
    }

    public function test_the_best_single_discount_applies_and_expired_ones_do_not(): void
    {
        $v = $this->variant();
        $p = ['type' => 'percent', 'audience' => 'retail'];
        Models\Promotion::create($p + ['name' => 'Ten', 'value' => 10]);
        Models\Promotion::create($p + ['name' => 'Old', 'value' => 50, 'ends_at' => now()->subMinute()]);
        Models\Promotion::create($p + ['name' => 'Soon', 'value' => 50, 'starts_at' => now()->addDay()]);
        Models\Promotion::create(['type' => 'fixed', 'audience' => 'retail', 'name' => 'Flat', 'value' => 50]);
        $this->assertSame(['1062.00', 'Ten'], [$this->price($v, '1')['price'], $this->price($v, '1')['discount_label']]);
    }

    public function test_other_selling_units_price_and_draw_stock_correctly(): void
    {
        $nails = $this->variant(['price' => 100, 'mrp' => 130, 'wholesale_price' => null], ['base_unit' => 'kg'], '60');
        $nails->units()->create(['unit' => 'box', 'factor' => 25]);
        $this->assertSame('250.00', $this->price($nails, '2.5')['total']);
        $this->assertSame('2500.00', $this->price($nails, '1', 'box')['price']);
        $this->addToCart($nails, '2', 'box')->assertStatus(422)->assertJsonPath('code', 'out_of_stock')->assertJsonPath('available', '2');
        $sheet = $this->variant();
        $this->addToCart($sheet, '1.5')->assertStatus(422);
        $this->addToCart($sheet, '1', 'box')->assertStatus(422);
    }

    public function test_coupons(): void
    {
        $v = $this->variant();
        $this->addToCart($v, '2');
        $make = fn ($c, $x = []) => Models\Coupon::create($x + ['code' => $c, 'type' => 'percent', 'value' => 10, 'audience' => 'all']);
        $make('TEN', ['max_discount' => 100]);
        $make('OLD', ['ends_at' => now()->subDay()]);
        $make('BIG', ['min_cart_value' => 9999]);
        $make('TRADE', ['audience' => 'wholesale']);
        $make('MINE', ['user_id' => $this->customer()->id]);
        $make('LAMI', ['category_id' => Models\Category::where('slug', 'laminates')->value('id')]);
        foreach (['NOPE', 'OLD', 'BIG', 'TRADE', 'MINE', 'LAMI'] as $c) {
            $this->postJson('/api/v1/cart/coupon', ['code' => $c])->assertStatus(422)->assertJsonPath('code', 'coupon');
        }
        $this->postJson('/api/v1/cart/coupon', ['code' => 'ten'])->assertOk()->assertJsonPath('coupon_discount', '100.00')->assertJsonPath('total', '2260.00');
    }
}
