<?php

namespace Tests\Feature;

use App\Domain\Orders\CheckoutService;
use App\Models;
use App\Support\BusinessException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Real parallel processes against a real database: no mocks and no shared transaction. */
class ConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    /** Runs $work in $n forked processes that all start together. Returns each one's answer. */
    private function race(int $n, callable $work): array
    {
        $dir = sys_get_temp_dir().'/race'.Str::random(6);
        mkdir($dir);
        DB::disconnect();
        $start = microtime(true) + 0.4;
        $pids = [];
        for ($i = 0; $i < $n; $i++) {
            if (($pid = pcntl_fork()) === 0) {
                try {
                    DB::reconnect();
                    usleep((int) max(0, ($start - microtime(true)) * 1e6));
                    $out = $work($i);
                } catch (BusinessException $e) {
                    $out = 'refused:'.$e->errorCode;
                } catch (\Throwable $e) {
                    $out = 'CRASH '.$e->getMessage();
                }
                file_put_contents("$dir/$i", $out);
                posix_kill(getmypid(), SIGKILL); // leave without running PHPUnit's shutdown code
            }
            $pids[] = $pid;
        }
        foreach ($pids as $p) {
            pcntl_waitpid($p, $status);
        }
        DB::reconnect();

        return array_map('file_get_contents', glob("$dir/*"));
    }

    private function cart(array $variants, int $qty): Models\Cart
    {
        $c = Models\Cart::create(['token' => (string) Str::uuid()]);
        foreach ($variants as $v) {
            $c->items()->create(['variant_id' => $v->id, 'unit' => 'sheet', 'quantity' => $qty]);
        }

        return $c;
    }

    private function buy(Models\Cart $c, string $total, ?string $key = null): string
    {
        return app(CheckoutService::class)->place($c, null, ['idempotency_key' => $key ?? (string) Str::uuid(), 'fulfilment' => 'pickup', 'payment_method' => 'cod', 'customer_name' => 'R', 'email' => 'r@example.test', 'phone' => '9876543210', 'expected_total' => $total])->number;
    }

    public function test_twelve_shoppers_racing_for_five_sheets(): void
    {
        $this->foundation();
        $a = $this->variant([], [], '5');
        $b = $this->variant([], [], '100');
        // Half the carts list the two items in the opposite order, which would deadlock without ordered locking.
        $carts = array_map(fn ($i) => $this->cart($i % 2 ? [$a, $b] : [$b, $a], 1), range(1, 12));
        $r = $this->race(12, fn ($i) => $this->buy($carts[$i], '2360.00'));
        $this->assertSame([], array_values(array_filter($r, fn ($x) => str_starts_with($x, 'CRASH'))));
        $won = array_filter($r, fn ($x) => str_starts_with($x, 'KP-'));
        $this->assertCount(5, $won);
        $this->assertCount(5, array_unique($won), 'order numbers must be unique');
        $this->assertSame([5.0, 5.0, 0.0], $this->stock($a));
        $this->assertSame([100.0, 5.0, 0.0], $this->stock($b));
    }

    public function test_a_double_click_from_two_connections(): void
    {
        $this->foundation();
        $v = $this->variant();
        $c = $this->cart([$v], 2);
        $r = $this->race(6, fn () => $this->buy($c, '2360.00', 'same-key-same-key-1234'));
        $this->assertCount(1, array_unique($r));
        $this->assertSame(1, Models\Order::count());
        $this->assertSame(2.0, $this->stock($v)[1]);
    }

    public function test_the_last_use_of_a_coupon_goes_to_one_person(): void
    {
        $this->foundation();
        $v = $this->variant([], [], '50');
        Models\Coupon::create(['code' => 'ONCE', 'type' => 'fixed', 'value' => 100, 'audience' => 'all', 'usage_limit' => 1]);
        $carts = array_map(function () use ($v) { $c = $this->cart([$v], 1); $c->update(['coupon_code' => 'ONCE']); return $c; }, range(1, 6));
        $r = $this->race(6, fn ($i) => $this->buy($carts[$i], '1080.00'));
        $this->assertCount(1, array_filter($r, fn ($x) => str_starts_with($x, 'KP-')), implode("\n", $r));
    }
}
