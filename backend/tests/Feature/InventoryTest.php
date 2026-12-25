<?php

namespace Tests\Feature;

use App\Models;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
        $this->actingAs($this->staff());
    }

    private function adjust(Models\ProductVariant $v, string $action, string $q, array $x = []) { return $this->postJson('/api/v1/admin/inventory/adjust', $x + ['variant_id' => $v->id, 'location_id' => $this->loc(), 'action' => $action, 'quantity' => $q, 'reason' => 'Test reason']); }

    public function test_every_change_is_in_the_ledger_and_balances(): void
    {
        $v = $this->variant();
        $b = Models\InventoryLocation::create(['code' => 'B', 'name' => 'Godown'])->id;
        $this->adjust($v, 'add', '5')->assertOk();
        $this->adjust($v, 'count', '12')->assertOk();
        $this->adjust($v, 'damage', '2')->assertOk();
        $this->adjust($v, 'transfer', '4', ['to_location_id' => $b])->assertOk();
        $this->adjust($v, 'remove', '7')->assertStatus(422);
        $this->adjust($v, 'remove', '1', ['reason' => ''])->assertStatus(422);
        $this->assertSame([6.0, 0.0, 2.0], $this->stock($v));
        foreach (Models\Inventory::where('variant_id', $v->id)->get() as $s) {
            foreach (['on_hand', 'damaged'] as $bucket) {
                $sum = Models\InventoryMovement::where('variant_id', $v->id)->where('location_id', $s->location_id)->where('bucket', $bucket)->sum('quantity');
                $this->assertEqualsWithDelta((float) $s->$bucket, (float) $sum, 0.0001);
            }
        }
        $m = $this->getJson("/api/v1/admin/inventory/movements?variant_id=$v->id")->json('data');
        $this->assertSame(['Staff', 'Test reason'], [$m[0]['user'], $m[0]['reason']]);
    }

    public function test_the_ledger_cannot_be_rewritten(): void
    {
        $this->variant();
        $this->expectException(QueryException::class);
        DB::table('inventory_movements')->update(['quantity' => 99, 'new_quantity' => 99]);
    }

    public function test_the_database_itself_refuses_negative_stock(): void
    {
        $v = $this->variant();
        $this->expectException(QueryException::class);
        DB::table('inventory')->where('variant_id', $v->id)->update(['on_hand' => -1]);
    }

    public function test_reserved_stock_cannot_be_adjusted_away(): void
    {
        $v = $this->variant();
        $this->addToCart($v, '6');
        $this->checkout('7580.00')->assertCreated();
        $this->adjust($v, 'remove', '5')->assertStatus(422)->assertJsonFragment(['message' => 'Only 4 can be removed; 6 is held for open orders.']);
        $this->adjust($v, 'remove', '4')->assertOk();
    }

    public function test_purchase_order_to_goods_received(): void
    {
        $v = $this->variant();
        $s = Models\Supplier::create(['name' => 'Mill', 'payment_days' => 30]);
        $po = $this->postJson('/api/v1/admin/purchase-orders', ['supplier_id' => $s->id, 'location_id' => $this->loc(), 'items' => [['variant_id' => $v->id, 'quantity' => '30', 'unit_cost' => '800', 'gst_rate' => '18']]])->assertOk()->assertJsonPath('data.grand_total', '28320.00')->json('data.id');
        $recv = fn ($ok, $bad = '0') => $this->postJson("/api/v1/admin/purchase-orders/$po/receive", ['items' => [['variant_id' => $v->id, 'accepted_quantity' => $ok, 'damaged_quantity' => $bad]]]);
        $recv('10')->assertStatus(422); // not approved
        $this->actingAs($this->staff('inventory-manager'))->postJson("/api/v1/admin/purchase-orders/$po/approve")->assertForbidden();
        $this->actingAs($this->staff())->postJson("/api/v1/admin/purchase-orders/$po/approve")->assertOk();
        $recv('10', '2')->assertOk()->assertJsonPath('data.status', 'partially_received');
        $this->assertSame([20.0, 0.0, 2.0], $this->stock($v));
        $this->assertSame('750.00', $v->fresh()->cost_price); // (10 × 700 + 10 × 800) / 20
        $recv('19')->assertStatus(422);
        $recv('18')->assertOk()->assertJsonPath('data.status', 'received');
        // Only the 28 good sheets are owed: 28 × 800 × 1.18
        $this->postJson("/api/v1/admin/suppliers/$s->id/payments", ['amount' => '6432', 'method' => 'cash', 'paid_on' => today()->toDateString()])->assertOk()->assertJsonPath('totals.outstanding', '20000.00');
        $this->postJson("/api/v1/admin/suppliers/$s->id/returns", ['variant_id' => $v->id, 'location_id' => $this->loc(), 'bucket' => 'damaged', 'quantity' => '2', 'amount' => '0', 'reason' => 'Broken corners'])->assertOk();
        $this->assertSame(0.0, $this->stock($v)[2]);
    }

    public function test_stock_take_upload(): void
    {
        $v = $this->variant(['sku' => 'AA-1']);
        $f = fn ($t) => ['reason' => 'Month end count', 'file' => \Illuminate\Http\UploadedFile::fake()->createWithContent('s.csv', $t)];
        $this->post('/api/v1/admin/inventory/import', $f("sku,counted_quantity\nAA-1,7\nZZ,1\n"))->assertJsonPath('saved', false);
        $this->assertSame(10.0, $this->stock($v)[0]);
        $this->post('/api/v1/admin/inventory/import', $f("sku,counted_quantity\nAA-1,7\n"))->assertJsonPath('saved', true);
        $this->assertSame(7.0, $this->stock($v)[0]);
    }
}
