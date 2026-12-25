<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_locations', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->string('name', 120);
            $t->string('address')->nullable();
            $t->boolean('is_default')->default(false);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX one_default_location ON inventory_locations (is_default) WHERE is_default');

        Schema::create('inventory', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->restrictOnDelete();
            $t->decimal('on_hand', 14, 3)->default(0);  // sellable stock physically present
            $t->decimal('reserved', 14, 3)->default(0); // promised to open orders
            $t->decimal('damaged', 14, 3)->default(0);  // present but not sellable
            $t->timestamps();
            $t->unique(['variant_id', 'location_id']);
        });
        DB::statement('ALTER TABLE inventory ADD CONSTRAINT stock_chk CHECK (on_hand >= 0 AND reserved >= 0 AND damaged >= 0 AND reserved <= on_hand)');

        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->restrictOnDelete();
            $t->string('bucket', 10)->default('on_hand'); // on_hand | damaged
            $t->string('type', 30)->index(); // opening, purchase, sale, adjustment, transfer_in, transfer_out, damage, return, purchase_return
            $t->decimal('quantity', 14, 3); // signed
            $t->decimal('previous_quantity', 14, 3);
            $t->decimal('new_quantity', 14, 3);
            $t->decimal('unit_cost', 12, 2)->nullable();
            $t->string('reason', 240);
            $t->nullableMorphs('reference');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('created_at')->useCurrent()->index();
            $t->index(['variant_id', 'created_at']);
        });
        DB::statement('ALTER TABLE inventory_movements ADD CONSTRAINT ledger_math_chk CHECK (previous_quantity + quantity = new_quantity)');
        // The ledger is append-only. Only the user link may change, when a staff account is removed.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ledger_is_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.user_id IS NULL AND (to_jsonb(NEW) - 'user_id') = (to_jsonb(OLD) - 'user_id') THEN RETURN NEW; END IF;
                RAISE EXCEPTION 'inventory_movements is append-only';
            END $$ LANGUAGE plpgsql;
            CREATE TRIGGER ledger_guard BEFORE UPDATE OR DELETE ON inventory_movements FOR EACH ROW EXECUTE FUNCTION ledger_is_append_only();
        SQL);

        Schema::create('suppliers', function (Blueprint $t) {
            $t->id();
            $t->string('name', 160);
            $t->string('contact_person', 120)->nullable();
            $t->string('phone', 20)->nullable();
            $t->string('email')->nullable();
            $t->string('gstin', 15)->nullable();
            $t->text('address')->nullable();
            $t->unsignedSmallInteger('payment_days')->default(30);
            $t->text('notes')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('purchase_orders', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->restrictOnDelete();
            $t->string('status', 30)->default('draft')->index(); // draft | approved | partially_received | received | cancelled
            $t->date('expected_at')->nullable();
            $t->decimal('subtotal', 14, 2)->default(0);
            $t->decimal('tax_total', 14, 2)->default(0);
            $t->decimal('grand_total', 14, 2)->default(0);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->timestamps();
        });
        Schema::create('purchase_order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->decimal('received_quantity', 14, 3)->default(0);
            $t->decimal('unit_cost', 12, 2); // before GST
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->unique(['purchase_order_id', 'variant_id']);
        });
        DB::statement('ALTER TABLE purchase_order_items ADD CONSTRAINT po_qty_chk CHECK (quantity > 0 AND received_quantity >= 0 AND received_quantity <= quantity)');
        Schema::create('goods_received_notes', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->string('supplier_invoice_no', 60)->nullable();
            $t->date('supplier_invoice_date')->nullable();
            $t->decimal('amount_due', 14, 2); // accepted goods plus GST
            $t->date('due_date')->nullable();
            $t->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('goods_received_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('goods_received_note_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->decimal('accepted_quantity', 14, 3);
            $t->decimal('damaged_quantity', 14, 3)->default(0);
            $t->decimal('unit_cost', 12, 2);
        });
        Schema::create('purchase_returns', function (Blueprint $t) {
            $t->id();
            $t->string('number', 40)->unique();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->foreignId('variant_id')->constrained('product_variants')->restrictOnDelete();
            $t->foreignId('location_id')->constrained('inventory_locations')->restrictOnDelete();
            $t->string('bucket', 10);
            $t->decimal('quantity', 14, 3);
            $t->decimal('amount', 14, 2);
            $t->string('reason', 240);
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('supplier_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $t->decimal('amount', 14, 2);
            $t->string('method', 30);
            $t->string('reference', 120)->nullable();
            $t->date('paid_on');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['supplier_payments', 'purchase_returns', 'goods_received_items', 'goods_received_notes', 'purchase_order_items', 'purchase_orders', 'suppliers', 'inventory_movements', 'inventory', 'inventory_locations'] as $x) {
            Schema::dropIfExists($x);
        }
        DB::statement('DROP FUNCTION IF EXISTS ledger_is_append_only');
    }
};
