<?php

namespace App\Domain\Pricing;

use App\Domain\Catalogue\CategoryTree;
use App\Models\PriceListItem;
use App\Models\PriceTier;
use App\Models\ProductVariant;
use App\Models\Promotion;
use App\Models\User;
use App\Support\BusinessException;
use App\Support\Num;

/**
 * The only place a selling price is decided.
 *
 * 1. Everyone starts from the retail price.
 * 2. An approved business buying at least the wholesale minimum starts from the wholesale price instead.
 * 3. The single best automatic discount applies: promotion, volume tier, or the customer's standing discount. They do not stack.
 * 4. A negotiated price-list price wins if it is lower still.
 * Coupons are separate and come off the cart afterwards.
 */
class PricingService
{
    private ?array $promotions = null;
    private ?array $tiers = null;
    private array $negotiated = [];

    public function __construct(private CategoryTree $tree) {}

    /** @return array{unit:string,factor:int,base_qty:int,mrp:int,list:int,price:int,source:string,discount:?string} money in paise, quantities in thousandths */
    public function price(ProductVariant $v, ?User $user, int $qtyMilli = 1000, ?string $unit = null): array
    {
        $product = $v->product;
        $unit = $unit ?: $product->base_unit;
        $factor = 1000;
        $override = null;
        if ($unit !== $product->base_unit) {
            $u = $v->units->firstWhere('unit', $unit) ?? throw new BusinessException("$v->sku is not sold by $unit.", 'bad_unit');
            $factor = Num::milli($u->factor);
            $override = $u->price;
        }
        $baseQty = Num::mulDiv($qtyMilli, $factor, 1000);
        $scale = fn ($money) => Num::mulDiv(Num::paise($money), $factor, 1000);

        $wholesale = $this->qualifies($v, $user, $baseQty);
        $retail = $override !== null ? Num::paise($override) : $scale($v->price);
        $start = $wholesale ? $scale($v->wholesale_price) : $retail;
        $source = $wholesale ? 'wholesale' : 'retail';

        [$price, $label] = $this->bestDiscount($v, $user, $start, $factor, $baseQty, $source);

        if ($wholesale && ($n = $this->negotiatedPrice($v, $user)) !== null && $scale($n) < $price) {
            [$price, $label, $source] = [$scale($n), null, 'negotiated'];
        }

        return ['unit' => $unit, 'factor' => $factor, 'base_qty' => $baseQty, 'mrp' => $scale($v->mrp), 'list' => $start, 'price' => $price, 'source' => $source, 'discount' => $label];
    }

    /** Below the wholesale minimum an approved business can still buy, at the retail price. */
    private function qualifies(ProductVariant $v, ?User $user, int $baseQty): bool
    {
        return $v->wholesale_price !== null && $user?->isWholesale() && $baseQty >= Num::milli($v->wholesale_moq);
    }

    private function bestDiscount(ProductVariant $v, ?User $user, int $start, int $factor, int $baseQty, string $source): array
    {
        $best = $start;
        $label = null;
        $try = function (int $candidate, string $name) use (&$best, &$label) {
            if ($candidate >= 0 && $candidate < $best) {
                [$best, $label] = [$candidate, $name];
            }
        };
        foreach ($this->activePromotions() as $p) {
            if ($this->matches($p, $v, $source)) {
                $off = $p->type === 'percent' ? Num::percent($start, $p->value) : Num::mulDiv(Num::paise($p->value), $factor, 1000);
                $try($start - $off, $p->name);
            }
        }
        foreach ($this->tiers() as $t) {
            if ($baseQty >= Num::milli($t->min_quantity) && $this->matches($t, $v, $source)) {
                $try($start - Num::percent($start, $t->percent_off), 'Volume '.Num::plain($t->percent_off).'%');
            }
        }
        if ($user && Num::milli($user->discount_percent) > 0) {
            $try($start - Num::percent($start, $user->discount_percent), 'Your discount '.Num::plain($user->discount_percent).'%');
        }

        return [$best, $label];
    }

    private function matches(object $rule, ProductVariant $v, string $source): bool
    {
        if ($rule->audience !== 'all' && $rule->audience !== $source) {
            return false;
        }
        if ($rule->product_id) {
            return $rule->product_id === $v->product_id;
        }

        return ! $rule->category_id || in_array($rule->category_id, $this->tree->ancestors($v->product->category_id), true);
    }

    private function negotiatedPrice(ProductVariant $v, User $user): ?string
    {
        $list = $user->business->priceList;
        if (! $list?->is_active) {
            return null;
        }
        $this->negotiated[$list->id] ??= PriceListItem::where('price_list_id', $list->id)->pluck('price', 'variant_id')->all();

        return $this->negotiated[$list->id][$v->id] ?? null;
    }

    private function activePromotions(): array
    {
        return $this->promotions ??= Promotion::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->get()->all();
    }

    private function tiers(): array { return $this->tiers ??= PriceTier::orderBy('min_quantity')->get()->all(); }

    /** Volume steps this viewer is allowed to see. Wholesale steps are only ever returned to approved businesses. */
    public function visibleTiers(ProductVariant $v, ?User $user): array
    {
        $source = $user?->isWholesale() && $v->wholesale_price !== null ? 'wholesale' : 'retail';

        return array_values(array_map(fn ($t) => ['min' => Num::plain($t->min_quantity), 'percent' => Num::plain($t->percent_off)],
            array_filter($this->tiers(), fn ($t) => $this->matches($t, $v, $source))));
    }
}
