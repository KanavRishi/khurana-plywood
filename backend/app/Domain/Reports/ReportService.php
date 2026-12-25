<?php

namespace App\Domain\Reports;

use App\Support\Num;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Every figure comes from live tables. Sales figures share one definition: the sales_lines view. */
class ReportService
{
    /** key => [title, needs cost permission] */
    public const REPORTS = ['sales' => ['Sales by day', false], 'profit' => ['Profit estimate by month', true], 'products' => ['Product sales', false], 'categories' => ['Category sales', false], 'customers' => ['Customer purchases', false], 'wholesale' => ['Wholesale sales', false], 'retail' => ['Retail sales', false],
        'inventory' => ['Stock and valuation', true], 'movements' => ['Stock movements', false], 'low-stock' => ['Low stock', false], 'purchases' => ['Purchases', true], 'gst' => ['GST summary by HSN', false], 'payments' => ['Payment reconciliation', false], 'refunds' => ['Returns and refunds', false]];

    private function range(Carbon $f, Carbon $t) { return [$f->copy()->startOfDay(), $t->copy()->endOfDay()]; }

    private function sales(Carbon $f, Carbon $t) { return DB::table('sales_lines')->whereBetween('sold_at', $this->range($f, $t)); }

    /** @return array{columns:array,rows:array} columns are [key, label, kind]; kind is text, money, qty, int or date */
    public function run(string $key, Carbon $f, Carbon $t): array
    {
        $r = $this->range($f, $t);
        [$cols, $q] = match ($key) {
            'sales' => [[['day', 'Date', 'date'], ['orders', 'Orders', 'int'], ['gross', 'Sales with GST', 'money'], ['taxable', 'Before GST', 'money'], ['tax', 'GST', 'money']], $this->sales($f, $t)->selectRaw('sold_at::date as day, count(distinct order_id) orders, sum(gross) gross, sum(taxable) taxable, sum(tax) tax')->groupByRaw('1')->orderByRaw('1')],
            'profit' => [[['month', 'Month', 'text'], ['taxable', 'Sales before GST', 'money'], ['cost', 'Cost of goods', 'money'], ['profit', 'Gross profit', 'money'], ['margin', 'Margin %', 'text']], $this->sales($f, $t)->selectRaw("to_char(sold_at,'YYYY-MM') as month, sum(taxable) taxable, sum(cost) as cost, sum(taxable)-sum(cost) profit, round(100*(sum(taxable)-sum(cost))/nullif(sum(taxable),0),1) margin")->groupByRaw('1')->orderByRaw('1')],
            'products' => [[['sku', 'SKU', 'text'], ['product_name', 'Product', 'text'], ['variant_label', 'Variation', 'text'], ['quantity', 'Quantity', 'qty'], ['orders', 'Orders', 'int'], ['gross', 'Sales with GST', 'money']], $this->sales($f, $t)->selectRaw('sku, product_name, variant_label, sum(quantity) quantity, count(distinct order_id) orders, sum(gross) gross')->groupBy('sku', 'product_name', 'variant_label')->orderByDesc('gross')],
            'categories' => [[['category_name', 'Category', 'text'], ['orders', 'Orders', 'int'], ['gross', 'Sales with GST', 'money'], ['share', 'Share %', 'text']], $this->sales($f, $t)->selectRaw("coalesce(category_name,'Custom work') category_name, count(distinct order_id) orders, sum(gross) gross, round(100*sum(gross)/nullif(sum(sum(gross)) over (),0),1) share")->groupByRaw('1')->orderByDesc('gross')],
            'customers' => [[['customer_name', 'Customer', 'text'], ['customer_type', 'Type', 'text'], ['orders', 'Orders', 'int'], ['gross', 'Sales with GST', 'money'], ['last', 'Last order', 'date']], $this->sales($f, $t)->selectRaw('min(customer_name) customer_name, min(customer_type) customer_type, count(distinct order_id) orders, sum(gross) gross, max(sold_at)::date as last')->groupByRaw('lower(email)')->orderByDesc('gross')],
            'wholesale', 'retail' => [[['order_number', 'Order', 'text'], ['day', 'Date', 'date'], ['customer_name', 'Customer', 'text'], ['payment_method', 'Payment', 'text'], ['gross', 'Sales with GST', 'money']], $this->sales($f, $t)->where('customer_type', $key)->selectRaw('order_number, min(sold_at)::date as day, min(customer_name) customer_name, min(payment_method) payment_method, sum(gross) gross')->groupBy('order_number')->orderBy('order_number')],
            'inventory' => [[['sku', 'SKU', 'text'], ['name', 'Product', 'text'], ['label', 'Variation', 'text'], ['on_hand', 'In stock', 'qty'], ['reserved', 'Reserved', 'qty'], ['damaged', 'Damaged', 'qty'], ['cost_price', 'Average cost', 'money'], ['value', 'Stock value', 'money']],
                DB::table('inventory as i')->join('product_variants as v', 'v.id', '=', 'i.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->selectRaw('v.sku, p.name, v.label, sum(i.on_hand) on_hand, sum(i.reserved) reserved, sum(i.damaged) damaged, v.cost_price, round(sum(i.on_hand)*v.cost_price,2) as value')->groupBy('v.id', 'p.name')->orderByDesc('value')],
            'movements' => [[['at', 'Date', 'text'], ['sku', 'SKU', 'text'], ['name', 'Product', 'text'], ['type', 'Type', 'text'], ['quantity', 'Change', 'qty'], ['new_quantity', 'Balance', 'qty'], ['reason', 'Reason', 'text'], ['by', 'By', 'text']],
                DB::table('inventory_movements as m')->join('product_variants as v', 'v.id', '=', 'm.variant_id')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('users as u', 'u.id', '=', 'm.user_id')->whereBetween('m.created_at', $r)->selectRaw("to_char(m.created_at,'YYYY-MM-DD HH24:MI') as at, v.sku, p.name, m.type, m.quantity, m.new_quantity, m.reason, coalesce(u.name,'System') as by")->orderByDesc('m.id')],
            'low-stock' => [[['sku', 'SKU', 'text'], ['name', 'Product', 'text'], ['label', 'Variation', 'text'], ['available', 'Available', 'qty'], ['low_stock_threshold', 'Alert level', 'qty']],
                DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('inventory as i', 'i.variant_id', '=', 'v.id')->whereNull('v.deleted_at')->whereNull('p.deleted_at')->where('v.is_active', true)->selectRaw('v.sku, p.name, v.label, coalesce(sum(i.on_hand-i.reserved),0) available, v.low_stock_threshold')->groupBy('v.id', 'p.name')->havingRaw('coalesce(sum(i.on_hand-i.reserved),0) <= v.low_stock_threshold')->orderBy('available')],
            'purchases' => [[['number', 'Receipt', 'text'], ['day', 'Date', 'date'], ['supplier', 'Supplier', 'text'], ['supplier_invoice_no', 'Supplier invoice', 'text'], ['amount_due', 'Amount with GST', 'money']], DB::table('goods_received_notes as g')->join('suppliers as s', 's.id', '=', 'g.supplier_id')->whereBetween('g.created_at', $r)->selectRaw('g.number, g.created_at::date as day, s.name supplier, g.supplier_invoice_no, g.amount_due')->orderBy('g.id')],
            'gst' => [[['hsn_code', 'HSN', 'text'], ['gst_rate', 'GST %', 'text'], ['supply', 'Supply', 'text'], ['taxable', 'Taxable value', 'money'], ['cgst', 'CGST', 'money'], ['sgst', 'SGST', 'money'], ['igst', 'IGST', 'money']], $this->gst($f, $t)],
            'payments' => [[['day', 'Date', 'date'], ['number', 'Order', 'text'], ['provider', 'Channel', 'text'], ['ref', 'Reference', 'text'], ['amount', 'Received', 'money'], ['refunded', 'Refunded', 'money']],
                DB::table('payments as p')->join('orders as o', 'o.id', '=', 'p.order_id')->where('p.status', 'captured')->whereBetween('p.captured_at', $r)->selectRaw("p.captured_at::date as day, o.number, p.provider || coalesce(' / ' || p.method, '') provider, coalesce(p.provider_payment_id, p.reference) as ref, p.amount, (select coalesce(sum(amount),0) from refunds r where r.payment_id = p.id and r.status <> 'failed') refunded")->orderBy('p.id')],
            'refunds' => [[['day', 'Date', 'date'], ['number', 'Order', 'text'], ['reason', 'Reason', 'text'], ['method', 'Method', 'text'], ['status', 'Status', 'text'], ['amount', 'Amount', 'money']], DB::table('refunds as r')->join('orders as o', 'o.id', '=', 'r.order_id')->whereBetween('r.created_at', $r)->selectRaw('r.created_at::date as day, o.number, r.reason, r.method, r.status, r.amount')->orderBy('r.id')],
        };

        return ['title' => self::REPORTS[$key][0], 'columns' => $cols, 'rows' => array_map(fn ($x) => (array) $x, $q instanceof \Illuminate\Support\Collection ? $q->all() : $q->limit(5000)->get()->all())];
    }

    private function gst(Carbon $f, Carbon $t)
    {
        $state = (string) \App\Support\Settings::get('state');
        $inter = "lower(coalesce(place_of_supply,'')) <> lower(?)";

        return $this->sales($f, $t)->selectRaw("hsn_code, gst_rate, case when $inter then 'Other state' else 'Same state' end supply, sum(taxable) taxable, sum(case when $inter then 0 else round(tax/2,2) end) cgst, sum(case when $inter then 0 else tax-round(tax/2,2) end) sgst, sum(case when $inter then tax else 0 end) igst", [$state, $state, $state, $state])->groupByRaw('1,2,3')->orderByRaw('1,2,3');
    }

    public function dashboard(Carbon $f, Carbon $t, bool $costs): array
    {
        $sum = fn (Carbon $a, Carbon $b) => $this->sales($a, $b)->selectRaw('coalesce(sum(gross),0) gross, coalesce(sum(taxable),0) taxable, coalesce(sum(cost),0) as cost, count(distinct order_id) orders')->first();
        $now = $sum($f, $t);
        $days = (int) $f->diffInDays($t) + 1;
        $prev = $sum($f->copy()->subDays($days), $f->copy()->subDay());
        $step = $days <= 45 ? 'day' : ($days <= 200 ? 'week' : 'month');
        $orders = DB::table('orders')->whereBetween('created_at', $this->range($f, $t));
        $stock = DB::table('product_variants as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('inventory as i', 'i.variant_id', '=', 'v.id')->whereNull('v.deleted_at')->whereNull('p.deleted_at')->where('v.is_active', true)->groupBy('v.id')->selectRaw('v.low_stock_threshold lim, v.cost_price, coalesce(sum(i.on_hand),0) on_hand, coalesce(sum(i.on_hand-i.reserved),0) free');
        $s = DB::query()->fromSub($stock, 's')->selectRaw('count(*) filter (where free <= 0) as "out", count(*) filter (where free > 0 and free <= lim) low, coalesce(sum(on_hand*cost_price),0) as value')->first();
        $n = fn ($v) => number_format((float) $v, 2, '.', '');

        return [
            'kpis' => ['revenue' => $n($now->gross), 'revenue_previous' => $n($prev->gross), 'orders' => $now->orders, 'orders_previous' => $prev->orders, 'average_order' => $n($now->orders ? $now->gross / $now->orders : 0),
                'today' => $n($sum(today(), today())->gross), 'month' => $n($sum(today()->startOfMonth(), today())->gross), 'pending' => DB::table('orders')->whereIn('status', ['pending', 'confirmed', 'processing', 'packed', 'ready_for_dispatch'])->count(), 'completed' => (clone $orders)->where('status', 'delivered')->count(), 'cancelled' => (clone $orders)->where('status', 'cancelled')->count(),
                'customers' => DB::table('users')->where('is_staff', false)->count(), 'wholesale_customers' => DB::table('business_profiles')->where('status', 'approved')->count(), 'low_stock' => $s->low, 'out_of_stock' => $s->out]
                + ($costs ? ['gross_profit' => $n($now->taxable - $now->cost), 'stock_value' => $n($s->value)] : []),
            'attention' => ['orders' => DB::table('orders')->whereNotNull('attention')->count(), 'businesses' => DB::table('business_profiles')->where('status', 'pending')->count(), 'quotes' => DB::table('quotations')->where('status', 'requested')->count(), 'returns' => DB::table('return_requests')->whereIn('status', ['requested', 'approved'])->count(), 'reviews' => DB::table('reviews')->where('status', 'pending')->count(), 'support' => DB::table('support_requests')->where('status', 'open')->count()],
            'step' => $step,
            'trend' => DB::select("SELECT to_char(d,'YYYY-MM-DD') as day, coalesce(sum(s.gross),0) gross, count(distinct s.order_id) orders, coalesce(sum(s.gross) filter (where s.customer_type='wholesale'),0) wholesale, coalesce(sum(s.gross) filter (where s.customer_type='retail'),0) retail".($costs ? ', coalesce(sum(s.taxable-s.cost),0) profit' : '')."
                FROM generate_series(date_trunc('$step', ?::timestamp), ?::timestamp, interval '1 $step') d LEFT JOIN sales_lines s ON date_trunc('$step', s.sold_at) = d AND s.sold_at BETWEEN ? AND ? GROUP BY d ORDER BY d", [$f->copy()->startOfDay(), $t->copy()->endOfDay(), ...$this->range($f, $t)]),
            'categories' => array_slice($this->run('categories', $f, $t)['rows'], 0, 6), 'products' => array_slice($this->run('products', $f, $t)['rows'], 0, 6), 'customers' => array_slice($this->run('customers', $f, $t)['rows'], 0, 5),
            'payments' => $this->sales($f, $t)->selectRaw('payment_method, sum(gross) gross')->groupBy('payment_method')->orderByDesc('gross')->get(),
        ];
    }

    /**
     * Stock advice from the last 90 days of sales.
     * Daily rate weighs the last 30 days double. Suggested order covers the supplier's lead time plus 30 days, less what is free and already on order.
     */
    public function insights(bool $costs): array
    {
        $rows = DB::select(<<<'SQL'
            WITH sold AS (SELECT variant_id, sum(quantity) q90, coalesce(sum(quantity) FILTER (WHERE sold_at > now() - interval '30 days'),0) q30, sum(taxable) taxable, sum(cost) AS cost, max(sold_at) last_sold FROM sales_lines WHERE sold_at > now() - interval '90 days' AND variant_id IS NOT NULL GROUP BY variant_id),
                 stock AS (SELECT variant_id, sum(on_hand) on_hand, sum(on_hand - reserved) free FROM inventory GROUP BY variant_id),
                 coming AS (SELECT i.variant_id, sum(i.quantity - i.received_quantity) q FROM purchase_order_items i JOIN purchase_orders o ON o.id = i.purchase_order_id WHERE o.status IN ('approved','partially_received') GROUP BY i.variant_id),
                 age AS (SELECT variant_id, min(created_at) first_in FROM inventory_movements GROUP BY variant_id)
            SELECT v.id, v.sku, p.name, v.label, p.base_unit unit, v.cost_price, v.lead_time_days lead, v.low_stock_threshold threshold, coalesce(s.q90,0) q90, coalesce(s.q30,0) q30, coalesce(s.taxable,0) taxable, coalesce(s.cost,0) AS cost, coalesce(k.on_hand,0) on_hand, coalesce(k.free,0) free, coalesce(c.q,0) coming,
                   (coalesce(s.q90,0) - coalesce(s.q30,0) + 2 * coalesce(s.q30,0)) / 120.0 AS rate, a.first_in
            FROM product_variants v JOIN products p ON p.id = v.product_id LEFT JOIN sold s ON s.variant_id = v.id LEFT JOIN stock k ON k.variant_id = v.id LEFT JOIN coming c ON c.variant_id = v.id LEFT JOIN age a ON a.variant_id = v.id
            WHERE v.deleted_at IS NULL AND p.deleted_at IS NULL AND v.is_active
        SQL);
        $reorder = $slow = $fast = $margin = [];
        foreach ($rows as $r) {
            $rate = (float) $r->rate;
            $base = ['variant_id' => $r->id, 'sku' => $r->sku, 'name' => $r->name, 'label' => $r->label, 'unit' => $r->unit, 'available' => Num::plain($r->free), 'sold_30' => Num::plain($r->q30), 'sold_90' => Num::plain($r->q90)];
            $cover = $rate > 0 ? (float) $r->free / $rate : null;
            $want = max($rate * ($r->lead + 30), (float) $r->threshold * 2) - (float) $r->free - (float) $r->coming;
            if ($want >= 1 && ((float) $r->free <= (float) $r->threshold || ($cover !== null && $cover <= $r->lead + 7))) {
                $reorder[] = $base + ['days_left' => $cover === null ? null : (int) floor(max(0, $cover)), 'on_order' => Num::plain($r->coming), 'suggested' => (string) (int) ceil($want)] + ($costs ? ['cost' => $r->cost_price, 'spend' => number_format(ceil($want) * (float) $r->cost_price, 2, '.', '')] : []);
            }
            if ((float) $r->q90 == 0 && (float) $r->on_hand > 0 && $r->first_in && now()->subDays(60)->gt($r->first_in)) {
                $slow[] = $base + ($costs ? ['value' => number_format((float) $r->on_hand * (float) $r->cost_price, 2, '.', '')] : []);
            }
            if ((float) $r->q30 > 0) {
                $fast[] = $base + ['days_left' => $cover === null ? null : (int) floor(max(0, $cover))];
            }
            if ($costs && (float) $r->taxable > 0) {
                $margin[] = $base + ['profit' => number_format((float) $r->taxable - (float) $r->cost, 2, '.', ''), 'margin' => number_format(100 * ((float) $r->taxable - (float) $r->cost) / (float) $r->taxable, 1)];
            }
        }
        usort($reorder, fn ($a, $b) => ($a['days_left'] ?? 9999) <=> ($b['days_left'] ?? 9999));
        usort($slow, fn ($a, $b) => (float) ($b['value'] ?? $b['available']) <=> (float) ($a['value'] ?? $a['available']));
        usort($fast, fn ($a, $b) => (float) $b['sold_30'] <=> (float) $a['sold_30']);
        usort($margin, fn ($a, $b) => (float) $b['profit'] <=> (float) $a['profit']);

        return ['reorder' => array_slice($reorder, 0, 50), 'slow' => array_slice($slow, 0, 30), 'fast' => array_slice($fast, 0, 15), 'margin' => array_slice($margin, 0, 15),
            // Manual removals far larger than usual for that item.
            'unusual' => DB::select("SELECT to_char(m.created_at,'YYYY-MM-DD HH24:MI') as at, v.sku, p.name, v.label, m.type, m.quantity, m.reason, coalesce(u.name,'System') as by FROM inventory_movements m JOIN product_variants v ON v.id=m.variant_id JOIN products p ON p.id=v.product_id LEFT JOIN users u ON u.id=m.user_id WHERE m.type IN ('adjustment','damage') AND m.bucket='on_hand' AND m.quantity < 0 AND m.created_at > now() - interval '30 days' AND abs(m.quantity) >= greatest(5, 0.2*m.previous_quantity) ORDER BY m.id DESC LIMIT 20"),
            'season' => DB::select("SELECT to_char(m,'YYYY-MM') as month, coalesce(sum(s.gross),0) gross, count(distinct s.order_id) orders FROM generate_series(date_trunc('month', now()::timestamp) - interval '11 months', date_trunc('month', now()::timestamp), interval '1 month') m LEFT JOIN sales_lines s ON date_trunc('month', s.sold_at)=m GROUP BY m ORDER BY m")];
    }
}
