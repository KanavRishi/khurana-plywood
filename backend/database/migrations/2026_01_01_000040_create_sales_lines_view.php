<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** One definition of "a sale" for every dashboard, report and insight: confirmed, not cancelled, net of returned goods. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE VIEW sales_lines AS
            SELECT o.id AS order_id, o.number AS order_number, o.confirmed_at AS sold_at, o.customer_type, o.payment_method, o.user_id, o.customer_name, o.email, o.gstin, o.place_of_supply,
                   i.id AS order_item_id, i.variant_id, v.product_id, i.product_name, i.variant_label, i.sku, i.category_name, i.brand_name, i.hsn_code, i.gst_rate, i.unit,
                   (i.base_quantity - i.returned_quantity) AS quantity,
                   round(i.line_total    * (1 - i.returned_quantity / i.base_quantity), 2) AS gross,
                   round(i.taxable_value * (1 - i.returned_quantity / i.base_quantity), 2) AS taxable,
                   round(i.tax_amount    * (1 - i.returned_quantity / i.base_quantity), 2) AS tax,
                   round(i.unit_cost * (i.base_quantity - i.returned_quantity), 2) AS cost
            FROM order_items i
            JOIN orders o ON o.id = i.order_id
            LEFT JOIN product_variants v ON v.id = i.variant_id
            WHERE o.confirmed_at IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM order_status_history h WHERE h.order_id = o.id AND h.to_status = 'cancelled' AND h.created_at >= o.confirmed_at)
        SQL);
    }

    public function down(): void { DB::statement('DROP VIEW IF EXISTS sales_lines'); }
};
