<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_lists', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120)->unique();
            $t->string('description', 240)->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('price_list_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->decimal('price', 12, 2);
            $t->unique(['price_list_id', 'variant_id']);
        });
        Schema::create('price_tiers', function (Blueprint $t) { // volume discounts
            $t->id();
            $t->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('audience', 20)->default('wholesale'); // retail | wholesale | all
            $t->decimal('min_quantity', 14, 3);
            $t->decimal('percent_off', 5, 2);
            $t->timestamps();
        });
        Schema::create('promotions', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('type', 10); // percent | fixed (per base unit)
            $t->decimal('value', 12, 2);
            $t->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('audience', 20)->default('retail');
            $t->boolean('is_active')->default(true);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamps();
        });
        Schema::create('coupons', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40)->unique();
            $t->string('description', 200)->nullable();
            $t->string('type', 10); // percent | fixed
            $t->decimal('value', 12, 2);
            $t->decimal('max_discount', 12, 2)->nullable();
            $t->decimal('min_cart_value', 12, 2)->default(0);
            $t->string('audience', 20)->default('all');
            $t->foreignId('category_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $t->unsignedInteger('usage_limit')->nullable();
            $t->unsignedInteger('per_customer_limit')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamps();
        });
        Schema::create('business_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('legal_name', 160);
            $t->string('trade_name', 160)->nullable();
            $t->string('gstin', 15)->index();
            $t->string('business_type', 40)->nullable();
            $t->string('status', 20)->default('pending')->index(); // pending | approved | rejected | suspended
            $t->string('status_note', 300)->nullable();
            $t->foreignId('price_list_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('credit_limit', 14, 2)->default(0);
            $t->unsignedSmallInteger('credit_days')->default(0);
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('carts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $t->uuid('token')->unique();
            $t->string('coupon_code', 40)->nullable();
            $t->timestamp('reminded_at')->nullable();
            $t->timestamps();
        });
        Schema::create('cart_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('cart_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->string('unit', 20);
            $t->decimal('quantity', 14, 3);
            $t->boolean('saved_for_later')->default(false);
            $t->timestamps();
            $t->unique(['cart_id', 'variant_id', 'unit']);
        });
        Schema::create('wishlist_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'product_id']);
        });
        Schema::create('delivery_zones', function (Blueprint $t) {
            $t->id();
            $t->string('name', 80);
            $t->string('pincode_prefix', 6)->default(''); // longest matching prefix wins
            $t->decimal('charge', 12, 2);
            $t->decimal('free_above', 12, 2)->nullable();
            $t->unsignedSmallInteger('days_min')->default(1);
            $t->unsignedSmallInteger('days_max')->default(3);
            $t->boolean('cod_allowed')->default(true);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique('pincode_prefix');
        });

        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->string('access_token', 64)->unique(); // lets a guest open their own order
            $t->string('idempotency_key', 80)->nullable()->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('customer_type', 20)->default('retail')->index();
            $t->string('status', 30)->index();
            $t->string('payment_method', 20)->index(); // razorpay | cod | credit | bank_transfer
            $t->string('payment_status', 30)->default('unpaid')->index();
            $t->string('fulfilment', 20)->default('delivery'); // delivery | pickup
            $t->string('customer_name', 120);
            $t->string('email');
            $t->string('phone', 20);
            $t->jsonb('shipping_address')->nullable();
            $t->jsonb('billing_address');
            $t->string('gstin', 15)->nullable();
            $t->string('business_name', 160)->nullable();
            $t->string('place_of_supply', 60)->nullable();
            $t->decimal('subtotal', 14, 2);
            $t->decimal('coupon_discount', 14, 2)->default(0);
            $t->foreignId('coupon_id')->nullable()->constrained()->nullOnDelete();
            $t->string('coupon_code', 40)->nullable();
            $t->decimal('delivery_charge', 12, 2)->default(0);
            $t->decimal('tax_total', 14, 2)->default(0); // already inside grand_total
            $t->decimal('grand_total', 14, 2);
            $t->decimal('paid_total', 14, 2)->default(0);
            $t->decimal('refunded_total', 14, 2)->default(0);
            $t->date('credit_due_on')->nullable();
            $t->string('locale', 5)->default('en');
            $t->text('customer_note')->nullable();
            $t->text('delivery_instructions')->nullable();
            $t->string('attention', 300)->nullable(); // set when a person must look at the order
            $t->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $t->string('delivery_person', 120)->nullable();
            $t->timestamp('payment_expires_at')->nullable()->index();
            $t->timestamp('confirmed_at')->nullable()->index();
            $t->timestamps();
            $t->index('created_at');
            $t->index(['user_id', 'created_at']);
        });
        DB::statement('ALTER TABLE orders ADD CONSTRAINT order_money_chk CHECK (grand_total >= 0 AND paid_total >= 0 AND refunded_total >= 0 AND refunded_total <= paid_total)');

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            // Everything below is a snapshot, so old invoices never change when the catalogue does.
            $t->string('product_name', 200);
            $t->string('variant_label', 200)->nullable();
            $t->string('sku', 60)->nullable();
            $t->string('brand_name', 120)->nullable();
            $t->string('category_name', 120)->nullable();
            $t->string('hsn_code', 10)->nullable();
            $t->jsonb('specs')->nullable();
            $t->string('unit', 20);
            $t->decimal('unit_factor', 14, 3)->default(1);
            $t->decimal('quantity', 14, 3);
            $t->decimal('base_quantity', 14, 3);
            $t->decimal('unit_mrp', 12, 2);
            $t->decimal('unit_price', 12, 2);
            $t->decimal('discount', 14, 2)->default(0);
            $t->decimal('line_total', 14, 2); // after discount, GST included
            $t->decimal('gst_rate', 5, 2);
            $t->decimal('taxable_value', 14, 2);
            $t->decimal('tax_amount', 14, 2);
            $t->decimal('unit_cost', 12, 2)->default(0); // per base unit, before GST
            $t->decimal('shipped_quantity', 14, 3)->default(0); // base units
            $t->decimal('returned_quantity', 14, 3)->default(0); // base units
            $t->index('order_id');
            $t->index('variant_id');
        });
        DB::statement('ALTER TABLE order_items ADD CONSTRAINT item_qty_chk CHECK (quantity > 0 AND shipped_quantity <= base_quantity AND returned_quantity <= shipped_quantity)');

        Schema::create('stock_reservations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->restrictOnDelete();
            $t->decimal('quantity', 14, 3); // still held
            $t->string('status', 20)->default('active')->index(); // active | consumed | released
            $t->timestamps();
        });
        Schema::create('order_status_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 30)->nullable();
            $t->string('to_status', 30);
            $t->string('note', 300)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent();
            $t->index('order_id');
        });
        Schema::create('order_notes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->text('body');
            $t->timestamps();
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('provider', 20); // razorpay | cash | bank_transfer | cheque | upi
            $t->string('provider_order_id', 80)->nullable()->index();
            $t->string('provider_payment_id', 80)->nullable()->unique();
            $t->string('method', 30)->nullable(); // upi, card, netbanking, wallet
            $t->string('status', 20)->default('created')->index(); // created | captured | failed
            $t->decimal('amount', 14, 2);
            $t->string('reference', 120)->nullable();
            $t->string('error', 300)->nullable();
            $t->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('captured_at')->nullable();
            $t->timestamps();
        });
        Schema::create('payment_events', function (Blueprint $t) { // webhook inbox, one row per provider event
            $t->id();
            $t->string('provider', 20);
            $t->string('event_id', 120);
            $t->string('type', 80);
            $t->jsonb('payload');
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
            $t->unique(['provider', 'event_id']);
        });
        Schema::create('return_requests', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3); // base units
            $t->string('reason', 60);
            $t->text('details')->nullable();
            $t->string('status', 20)->default('requested')->index(); // requested | approved | rejected | received
            $t->string('staff_note', 300)->nullable();
            $t->timestamps();
        });
        Schema::create('refunds', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('payment_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('idempotency_key', 80)->unique();
            $t->decimal('amount', 14, 2);
            $t->string('method', 30);
            $t->string('provider_refund_id', 80)->nullable()->unique();
            $t->string('status', 20)->default('pending'); // pending | processed | failed
            $t->string('reason', 240);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('shipments', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->string('carrier', 80)->nullable();
            $t->string('tracking_number', 120)->nullable();
            $t->string('vehicle_number', 30)->nullable();
            $t->string('driver_phone', 20)->nullable();
            $t->timestamp('dispatched_at');
            $t->timestamp('delivered_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('shipment_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('shipment_id')->constrained()->cascadeOnDelete();
            $t->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3); // base units
        });
        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $t->jsonb('seller'); // seller details as they were on the invoice date
            $t->decimal('taxable_total', 14, 2);
            $t->decimal('cgst', 14, 2)->default(0);
            $t->decimal('sgst', 14, 2)->default(0);
            $t->decimal('igst', 14, 2)->default(0);
            $t->decimal('grand_total', 14, 2);
            $t->timestamp('issued_at');
            $t->timestamps();
        });
        Schema::create('quotations', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->string('access_token', 64)->unique();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('status', 20)->default('requested')->index(); // requested | quoted | accepted | declined | expired | converted
            $t->string('customer_name', 120);
            $t->string('email');
            $t->string('phone', 20);
            $t->string('business_name', 160)->nullable();
            $t->string('pincode', 6)->nullable();
            $t->text('message')->nullable();
            $t->string('attachment_path')->nullable();
            $t->string('attachment_name')->nullable();
            $t->text('staff_reply')->nullable();
            $t->decimal('delivery_charge', 12, 2)->default(0);
            $t->decimal('grand_total', 14, 2)->default(0);
            $t->date('valid_until')->nullable();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('quoted_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('quotation_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('quotation_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('description', 300);
            $t->string('dimensions', 120)->nullable();
            $t->decimal('quantity', 14, 3);
            $t->string('unit', 20)->default('piece');
            $t->decimal('unit_price', 12, 2)->nullable(); // GST included
            $t->decimal('gst_rate', 5, 2)->default(18);
        });
        Schema::create('support_requests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 120);
            $t->string('email')->nullable();
            $t->string('phone', 20);
            $t->string('subject', 160);
            $t->text('message');
            $t->string('status', 20)->default('open')->index(); // open | answered | closed
            $t->text('reply')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['support_requests', 'quotation_items', 'quotations', 'invoices', 'shipment_items', 'shipments', 'refunds', 'return_requests', 'payment_events', 'payments', 'order_notes', 'order_status_history', 'stock_reservations', 'order_items', 'orders', 'delivery_zones', 'wishlist_items', 'cart_items', 'carts', 'business_profiles', 'coupons', 'promotions', 'price_tiers', 'price_list_items', 'price_lists'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
