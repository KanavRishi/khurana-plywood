<?php

namespace App\Providers;

use App\Domain\Catalogue\CategoryTree;
use App\Domain\Pricing\PricingService;
use App\Models;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(CategoryTree::class);
        $this->app->scoped(PricingService::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction() && ! $this->app->runningInConsole());
        Model::preventSilentlyDiscardingAttributes();

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute((int) config('shop.api_per_minute'))->by($r->user()?->id ?: $r->ip()));
        RateLimiter::for('login', fn (Request $r) => [Limit::perMinute(6)->by(strtolower((string) $r->input('email')).'|'.$r->ip()), Limit::perMinute(40)->by($r->ip())]);
        RateLimiter::for('otp', fn (Request $r) => [Limit::perMinute(3)->by(strtolower((string) $r->input('email', $r->user()?->email)).'|'.$r->ip()), Limit::perHour(30)->by($r->ip())]);
        RateLimiter::for('forms', fn (Request $r) => Limit::perMinute(8)->by($r->user()?->id ?: $r->ip()));

        // Admin edits to these records are written to the audit log with before and after values.
        foreach ([Models\Category::class, Models\Brand::class, Models\Attribute::class, Models\Product::class, Models\ProductVariant::class, Models\Coupon::class, Models\Promotion::class, Models\PriceTier::class, Models\PriceList::class,
            Models\PriceListItem::class, Models\BusinessProfile::class, Models\Supplier::class, Models\PurchaseOrder::class, Models\SupplierPayment::class, Models\Refund::class, Models\DeliveryZone::class, Models\InventoryLocation::class, Models\Banner::class, Models\Review::class, Models\User::class] as $m) {
            foreach (['created', 'updated', 'deleted'] as $event) {
                $m::$event(fn (Model $x) => self::audit($x, $event));
            }
        }
    }

    private static function audit(Model $x, string $event): void
    {
        $u = auth()->user();
        if (! $u?->is_staff) {
            return;
        }
        $noise = array_flip(['updated_at', 'created_at', 'password', 'remember_token', 'search_text', 'sales_count', 'rating_avg', 'rating_count', 'min_price']);
        $after = array_diff_key($event === 'updated' ? $x->getChanges() : $x->getAttributes(), $noise);
        if ($event === 'updated' && ! $after) {
            return;
        }
        Models\AuditLog::create(['user_id' => $u->id, 'action' => strtolower(class_basename($x)).".$event", 'subject_type' => $x->getMorphClass(), 'subject_id' => $x->getKey(),
            'before' => $event === 'updated' ? array_intersect_key($x->getPrevious(), $after) : null, 'after' => $event === 'deleted' ? null : $after, 'ip' => request()->ip(), 'created_at' => now()]);
    }
}
