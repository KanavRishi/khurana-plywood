<?php

namespace Tests\Feature;

use App\Domain\Orders\OrderWorkflow;
use App\Models;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private Models\ProductVariant $v;

    private Order $o;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
        $this->v = $this->variant();
        $this->addToCart($this->v, '2');
        $t = $this->checkout('2860.00', 'razorpay')->assertCreated()->assertJsonPath('needs_payment', true)->json('token');
        Http::preventStrayRequests();
        Http::fake(['*/orders' => Http::response(['id' => 'order_1']), '*/payments/pay_1' => Http::response(['id' => 'pay_1', 'order_id' => 'order_1', 'status' => 'captured', 'amount' => 286000, 'method' => 'upi']),
            '*/payments/pay_1/refund' => Http::sequence()->push(['id' => 'rfnd_1', 'status' => 'processed'])->push(['id' => 'rfnd_2', 'status' => 'processed']), '*/payments/pay_x' => Http::response(['id' => 'pay_x', 'order_id' => 'order_OTHER', 'status' => 'captured', 'amount' => 100])]);
        $this->postJson("/api/v1/orders/$t/pay")->assertOk()->assertJsonPath('amount', 286000)->assertDontSee('test_secret');
        $this->o = Order::first();
    }

    private function verify(string $pay, ?string $sig = null) { return $this->postJson("/api/v1/orders/{$this->o->access_token}/verify-payment", ['razorpay_order_id' => 'order_1', 'razorpay_payment_id' => $pay, 'razorpay_signature' => $sig ?? hash_hmac('sha256', "order_1|$pay", 'test_secret')]); }

    private function hook(string $event, array $entity, string $id, ?string $secret = 'hook_secret', string $kind = 'payment')
    {
        $raw = json_encode(['event' => $event, 'payload' => [$kind => ['entity' => $entity]]]);

        return $this->call('POST', '/api/v1/payments/razorpay/webhook', [], [], [], ['HTTP_X-Razorpay-Signature' => hash_hmac('sha256', $raw, $secret), 'HTTP_X-Razorpay-Event-Id' => $id, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $raw);
    }

    private array $paid = ['id' => 'pay_1', 'order_id' => 'order_1', 'amount' => 286000, 'method' => 'upi'];

    public function test_a_browser_claim_without_a_valid_signature_is_refused(): void
    {
        $this->verify('pay_1', 'forged')->assertStatus(422);
        $this->verify('pay_x')->assertStatus(422); // signed, but Razorpay says it belongs to another order
        $this->assertSame(['payment_processing', '0.00'], [$this->o->fresh()->status, $this->o->fresh()->paid_total]);
        $this->verify('pay_1')->assertOk()->assertJsonPath('status', 'confirmed');
        $this->assertSame(['paid', '2860.00'], [$this->o->fresh()->payment_status, $this->o->fresh()->paid_total]);
    }

    public function test_repeated_and_competing_notices_count_once(): void
    {
        $this->hook('payment.captured', $this->paid, 'evt_1')->assertOk();
        $this->hook('payment.captured', $this->paid, 'evt_1')->assertOk();
        $this->hook('order.paid', $this->paid, 'evt_2')->assertOk();
        $this->verify('pay_1')->assertOk();
        $o = $this->o->fresh();
        $this->assertSame(['confirmed', '2860.00', null], [$o->status, $o->paid_total, $o->attention]);
        $this->assertSame(1, $o->payments()->where('status', 'captured')->count());
        $this->assertSame(1, $o->history()->where('to_status', 'confirmed')->count());
        $this->assertSame(2, Models\PaymentEvent::count());
    }

    public function test_forged_webhooks_are_refused(): void
    {
        $this->hook('payment.captured', $this->paid, 'evt_1', 'wrong')->assertStatus(400);
        $this->assertSame('payment_processing', $this->o->fresh()->status);
        $this->assertSame(0, Models\PaymentEvent::count());
    }

    public function test_a_failed_attempt_leaves_the_order_open(): void
    {
        $this->hook('payment.failed', ['id' => 'pay_0', 'order_id' => 'order_1', 'amount' => 286000, 'error_description' => 'Bank declined'], 'evt_0')->assertOk();
        $this->assertSame('payment_processing', $this->o->fresh()->status);
        $this->hook('payment.captured', $this->paid, 'evt_1')->assertOk();
        $this->assertSame('confirmed', $this->o->fresh()->status);
    }

    public function test_expiry_frees_stock_and_a_late_payment_recovers_or_is_flagged(): void
    {
        $w = app(OrderWorkflow::class);
        $this->assertSame(0, $w->expireUnpaid());
        $this->travel(31)->minutes();
        $this->assertSame(1, $w->expireUnpaid());
        $this->assertSame([10.0, 0.0, 0.0], $this->stock($this->v));
        $this->hook('payment.captured', $this->paid, 'evt_1')->assertOk();
        $this->assertSame('confirmed', $this->o->fresh()->status);
        $this->assertSame(2.0, $this->stock($this->v)[1]);
    }

    public function test_a_late_payment_without_stock_asks_for_a_person(): void
    {
        $this->travel(31)->minutes();
        app(OrderWorkflow::class)->expireUnpaid();
        app(\App\Domain\Inventory\InventoryService::class)->change($this->v->id, $this->loc(), -10000, 'adjustment', 'gone');
        $this->hook('payment.captured', $this->paid, 'evt_1')->assertOk();
        $o = $this->o->fresh();
        $this->assertSame(['cancelled', '2860.00'], [$o->status, $o->paid_total]);
        $this->assertStringContainsString('refund', $o->attention);
    }

    public function test_refunds_never_exceed_what_was_paid(): void
    {
        $this->verify('pay_1');
        $this->actingAs($this->staff('accountant'));
        $go = fn ($a, $k) => $this->postJson("/api/v1/admin/orders/{$this->o->id}/refunds", ['amount' => $a, 'method' => 'razorpay', 'reason' => 'Damaged sheet', 'key' => str_pad($k, 20, 'k')]);
        $go('1000.00', 'a')->assertOk();
        $go('1000.00', 'a')->assertOk(); // the same click twice
        $this->assertSame('1000.00', $this->o->fresh()->refunded_total);
        $go('1860.01', 'b')->assertStatus(422);
        $go('1860.00', 'c')->assertOk();
        $this->assertSame(['2860.00', 'refunded'], [$this->o->fresh()->refunded_total, $this->o->fresh()->payment_status]);
        $this->hook('refund.failed', ['id' => 'rfnd_1'], 'evt_9', 'hook_secret', 'refund')->assertOk();
        $this->assertNotNull($this->o->fresh()->attention);
    }
}
