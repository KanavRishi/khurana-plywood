<?php

namespace Tests\Feature;

use App\Domain\Reports\ReportService;
use App\Models;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
    }

    private function order(Models\ProductVariant $v, string $qty, string $total): Order
    {
        $this->addToCart($v, $qty);
        $this->checkout($total)->assertCreated();
        $this->actingAs($this->staff());

        return Order::latest('id')->first();
    }

    public function test_part_dispatch_delivery_return_and_reports(): void
    {
        $v = $this->variant();
        $o = $this->order($v, '4', '5220.00');
        $u = "/api/v1/admin/orders/$o->id";
        $item = $o->items->first()->id;
        $this->postJson("$u/dispatch", ['items' => [$item => '4']])->assertStatus(422); // not confirmed yet
        $this->postJson("$u/status", ['status' => 'delivered'])->assertStatus(422);
        $this->postJson("$u/status", ['status' => 'confirmed'])->assertOk();
        $this->postJson("$u/dispatch", ['items' => [$item => '1']])->assertOk()->assertJsonPath('order.status', 'confirmed');
        $this->assertSame([9.0, 3.0, 0.0], $this->stock($v));
        $this->postJson("$u/cancel", ['reason' => 'too late'])->assertStatus(422);
        $this->postJson("$u/dispatch", ['items' => [$item => '4']])->assertStatus(422);
        $this->postJson("$u/dispatch", ['items' => [$item => '3']])->assertOk()->assertJsonPath('order.status', 'shipped');
        $this->assertSame([6.0, 0.0, 0.0], $this->stock($v));
        $this->postJson("$u/status", ['status' => 'delivered'])->assertOk();
        $this->postJson("$u/payments", ['amount' => '9999', 'provider' => 'cash'])->assertStatus(422);
        $this->postJson("$u/payments", ['amount' => '5220.00', 'provider' => 'cash'])->assertOk()->assertJsonPath('order.payment_status', 'paid');

        $r = "/api/v1/orders/$o->access_token/returns";
        $this->postJson($r, ['item_id' => $item, 'quantity' => '5', 'reason' => 'damaged'])->assertStatus(422);
        $this->postJson($r, ['item_id' => $item, 'quantity' => '1', 'reason' => 'damaged'])->assertOk();
        $this->postJson($r, ['item_id' => $item, 'quantity' => '4', 'reason' => 'damaged'])->assertStatus(422); // one is already on its way back
        $id = Models\ReturnRequest::first()->id;
        $this->postJson("/api/v1/admin/returns/$id", ['action' => 'receive', 'sellable' => true])->assertStatus(422);
        $this->postJson("/api/v1/admin/returns/$id", ['action' => 'approve'])->assertOk();
        $this->postJson("/api/v1/admin/returns/$id", ['action' => 'receive', 'sellable' => false])->assertOk();
        $this->assertSame([6.0, 0.0, 1.0], $this->stock($v));

        // 3 kept × 1180 = 3540 with GST, 3000 before it; cost 3 × 700.
        $row = app(ReportService::class)->run('profit', now()->subDay(), now())['rows'][0];
        $this->assertSame(['3000.00', '2100.00', '900.00', '30.0'], [$row['taxable'], $row['cost'], $row['profit'], $row['margin']]);
        $gst = app(ReportService::class)->run('gst', now()->subDay(), now())['rows'][0];
        $this->assertSame(['3000.00', '270.00', '270.00', '0'], [$gst['taxable'], $gst['cgst'], $gst['sgst'], $gst['igst']]);
        $d = $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->assertSame(['3540.00', '900.00', 1], [$d->json('kpis.revenue'), $d->json('kpis.gross_profit'), $d->json('kpis.orders')]);
        $this->assertArrayNotHasKey('gross_profit', $this->actingAs($this->staff('inventory-manager'))->getJson('/api/v1/admin/dashboard')->json('kpis'));
    }

    public function test_cancelling_gives_stock_back_and_drops_out_of_sales(): void
    {
        $v = $this->variant();
        $o = $this->order($v, '4', '5220.00');
        $this->postJson("/api/v1/admin/orders/$o->id/status", ['status' => 'confirmed']);
        $this->postJson("/api/v1/admin/orders/$o->id/cancel", ['reason' => 'Customer asked'])->assertOk();
        $this->assertSame([10.0, 0.0, 0.0], $this->stock($v));
        $this->assertSame([], app(ReportService::class)->run('sales', now()->subDay(), now())['rows']);
        $this->postJson("/api/v1/admin/orders/$o->id/cancel", ['reason' => 'again'])->assertStatus(422);
    }

    public function test_every_report_runs_and_exports(): void
    {
        $o = $this->order($this->variant(), '1', '1680.00');
        $this->postJson("/api/v1/admin/orders/$o->id/status", ['status' => 'confirmed']);
        foreach (array_keys(ReportService::REPORTS) as $k) {
            $this->getJson("/api/v1/admin/reports/$k")->assertOk()->assertJsonStructure(['title', 'columns', 'rows']);
        }
        foreach (['csv', 'xlsx', 'pdf'] as $f) {
            $this->get("/api/v1/admin/reports/sales?format=$f")->assertOk();
        }
        $this->getJson('/api/v1/admin/insights')->assertOk();
        $this->actingAs($this->staff('sales-manager'))->getJson('/api/v1/admin/reports/profit')->assertForbidden();
    }

    public function test_tax_invoice_numbers_run_in_order_and_split_gst(): void
    {
        $v = $this->variant();
        $a = $this->order($v, '1', '1680.00');
        $this->get("/api/v1/admin/orders/$a->id/invoice")->assertStatus(422); // not confirmed
        $this->postJson("/api/v1/admin/orders/$a->id/status", ['status' => 'confirmed']);
        $this->assertStringStartsWith('%PDF', $this->get("/api/v1/admin/orders/$a->id/invoice")->assertOk()->getContent());
        $this->get("/api/v1/admin/orders/$a->id/invoice")->assertOk();
        $this->assertSame(1, Models\Invoice::count());
        $i = Models\Invoice::first();
        $this->assertMatchesRegularExpression('#^KP/\d\d-\d\d/00001$#', $i->number);
        $this->assertSame([(float) $i->grand_total, 0.0], [(float) $i->taxable_total + (float) $i->cgst + (float) $i->sgst, (float) $i->igst]);
        $a->update(['place_of_supply' => 'Delhi']);
        $this->assertSame('0.00', app(\App\Domain\Orders\InvoiceService::class)->tax($a)['cgst']);
        $this->get("/api/v1/admin/orders/$a->id/packing-slip")->assertOk();
    }
}
