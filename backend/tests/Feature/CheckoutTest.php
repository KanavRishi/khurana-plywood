<?php

namespace Tests\Feature;

use App\Models;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
    }

    public function test_guest_checkout_holds_stock_and_adds_up(): void
    {
        $v = $this->variant();
        $w = $this->variant(['price' => 333.33, 'mrp' => 400]);
        Models\Coupon::create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'audience' => 'all', 'per_customer_limit' => 1]);
        $this->addToCart($v, '2');
        $this->addToCart($w, '3');
        $this->postJson('/api/v1/cart/coupon', ['code' => 'TEN'])->assertOk();
        // 2360 + 999.99 = 3359.99, less 336.00 coupon, plus 500 delivery
        $r = $this->checkout('3523.99')->assertCreated();
        $o = Order::with('items')->first();
        $this->assertSame([10.0, 2.0, 0.0], $this->stock($v));
        $this->assertSame('3523.99', $o->grand_total);
        $this->assertSame('pending', $o->status);
        $lines = $o->items->sum(fn ($i) => (float) $i->line_total);
        $this->assertEqualsWithDelta((float) $o->grand_total - 500, $lines, 0.001);
        foreach ($o->items as $i) {
            $this->assertEqualsWithDelta((float) $i->line_total, (float) $i->taxable_value + (float) $i->tax_amount, 0.001);
        }
        $this->getJson('/api/v1/cart')->assertJsonPath('count', 0);
        $this->getJson('/api/v1/orders/'.$r->json('token'))->assertOk()->assertJsonPath('order.number', $o->number)->assertDontSee('unit_cost');
        $this->getJson("/api/v1/orders/$o->id")->assertNotFound();
        // the same person cannot use the coupon twice, even as a guest
        $this->addToCart($v, '2');
        $this->postJson('/api/v1/cart/coupon', ['code' => 'TEN']);
        $this->checkout('2624.00')->assertStatus(409)->assertJsonPath('code', 'coupon');
    }

    public function test_the_same_submission_twice_makes_one_order(): void
    {
        $v = $this->variant();
        $this->addToCart($v);
        $key = ['idempotency_key' => (string) Str::uuid()];
        $a = $this->checkout('1680.00', 'cod', $key)->assertCreated()->json('number');
        $this->assertSame($a, $this->checkout('1680.00', 'cod', $key)->assertCreated()->json('number'));
        $this->assertSame(1, Order::count());
        $this->assertSame(1.0, $this->stock($v)[1]);
    }

    public function test_changed_prices_and_lost_stock_stop_the_order(): void
    {
        $v = $this->variant();
        $this->addToCart($v, '3');
        $v->update(['price' => 1200]);
        $this->checkout('4040.00')->assertStatus(409)->assertJsonPath('code', 'total_changed')->assertJsonPath('total', '4100.00');
        app(\App\Domain\Inventory\InventoryService::class)->change($v->id, $this->loc(), -8000, 'adjustment', 'sold at counter');
        $this->checkout('4100.00')->assertStatus(409)->assertJsonPath('code', 'cart_changed');
        $this->assertSame(0, Order::count());
        $this->assertSame([2.0, 0.0, 0.0], $this->stock($v));
    }

    public function test_history_keeps_the_original_name_and_price(): void
    {
        $v = $this->variant([], ['name' => 'Original']);
        $this->addToCart($v);
        $t = $this->checkout('1680.00')->json('token');
        $v->update(['price' => 1]);
        $v->product->update(['name' => 'Renamed']);
        $this->getJson("/api/v1/orders/$t")->assertJsonPath('order.items.0.name', 'Original')->assertJsonPath('order.items.0.price', '1180.00');
    }

    public function test_payment_rules_delivery_and_pickup(): void
    {
        $v = $this->variant([], [], '100');
        $this->addToCart($v, '30');
        $this->checkout('35900.00')->assertStatus(422)->assertJsonPath('code', 'payment_method'); // over the COD limit
        $this->checkout('35400.00', 'bank_transfer', ['fulfilment' => 'pickup', 'shipping_address' => null])->assertCreated();
        Models\DeliveryZone::query()->delete();
        $this->addToCart($v);
        $this->checkout('1180.00')->assertStatus(422)->assertJsonPath('code', 'not_serviceable');
        $this->checkout('1680.00', 'cod', ['gstin' => 'WRONG'])->assertStatus(422);
    }

    public function test_credit_limit_and_overdue_bills(): void
    {
        $v = $this->variant([], [], '100');
        $u = $this->customer(['credit_limit' => 12000, 'credit_days' => 30]);
        $this->actingAs($u);
        $this->addToCart($v, '10');
        $this->checkout('10500.00', 'credit')->assertCreated();
        $this->assertSame(today()->addDays(30)->toDateString(), Order::first()->credit_due_on->toDateString());
        $this->addToCart($v, '5');
        $this->checkout('5500.00', 'credit')->assertStatus(422)->assertJsonPath('code', 'credit_limit')->assertJsonPath('available_credit', '1500.00');
        $u->business->update(['credit_limit' => 90000]);
        $this->travel(31)->days();
        $this->checkout('5500.00', 'credit')->assertStatus(422)->assertJsonPath('code', 'credit_overdue');
        $this->app['auth']->logout();
        $this->addToCart($v);
        $this->checkout('1680.00', 'credit')->assertStatus(422);
    }

    public function test_guest_cart_follows_the_customer_at_sign_in(): void
    {
        $v = $this->variant();
        $this->addToCart($v, '2');
        $u = $this->customer();
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'secret-123'])->assertOk();
        $this->getJson('/api/v1/cart')->assertJsonPath('lines.0.quantity', '2');
    }

    public function test_a_guest_cart_survives_the_session_being_overwritten(): void
    {
        $v = $this->variant();
        $this->addToCart($v, '2');
        $this->flushSession(); // what a slower overlapping request can do
        $this->getJson('/api/v1/cart')->assertJsonPath('lines.0.quantity', '2');
    }

    public function test_bulk_order_reports_bad_rows(): void
    {
        $v = $this->variant(['sku' => 'GOOD-1']);
        $this->postJson('/api/v1/cart/bulk', ['text' => "SKU,Qty\ngood-1, 4\nMISSING 2\nGOOD-1 abc\nGOOD-1 99"])->assertOk()->assertJsonPath('added', 1)->assertJsonCount(3, 'errors')->assertJsonPath('cart.lines.0.quantity', '4');
    }

    public function test_quotation_becomes_an_order(): void
    {
        $v = $this->variant();
        $t = $this->postJson('/api/v1/quotes', ['customer_name' => 'A', 'email' => 'a@example.test', 'phone' => '9876543210', 'items' => [['variant_id' => $v->id, 'description' => 'Ply 18 mm', 'quantity' => '4', 'unit' => 'sheet'], ['description' => 'Cut panels', 'dimensions' => '600 × 400 mm', 'quantity' => '2', 'unit' => 'piece']]])->assertCreated()->json('token');
        $body = ['idempotency_key' => (string) Str::uuid(), 'fulfilment' => 'delivery', 'payment_method' => 'cod', 'shipping_address' => $this->address()];
        $this->postJson("/api/v1/quotes/$t/accept", $body)->assertStatus(422); // no price yet
        $q = Models\Quotation::first();
        $this->actingAs($this->staff())->putJson("/api/v1/admin/quotations/$q->id", ['valid_until' => today()->addWeek()->toDateString(), 'delivery_charge' => '300', 'items' => [['variant_id' => $v->id, 'description' => 'Ply 18 mm', 'quantity' => '4', 'unit' => 'sheet', 'unit_price' => '1100', 'gst_rate' => '18'], ['description' => 'Cut panels', 'quantity' => '2', 'unit' => 'piece', 'unit_price' => '250', 'gst_rate' => '18']]])->assertOk()->assertJsonPath('data.grand_total', '5200.00');
        $this->app['auth']->logout();
        $a = $this->postJson("/api/v1/quotes/$t/accept", $body)->assertCreated()->json('number');
        $this->assertSame($a, $this->postJson("/api/v1/quotes/$t/accept", $body)->json('number'));
        $this->assertSame('5200.00', Order::first()->grand_total);
        $this->assertSame(4.0, $this->stock($v)[1]);
    }
}
