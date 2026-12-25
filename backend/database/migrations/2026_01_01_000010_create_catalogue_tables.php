<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('categories')->restrictOnDelete();
            $t->string('name', 120);
            $t->jsonb('i18n')->default('{}'); // {"hi":{"name":"","description":""},"pa":{...}}
            $t->string('slug', 140)->unique();
            $t->text('description')->nullable();
            $t->string('material', 30)->default('ply'); // drives the drawn material artwork
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_visible')->default(true);
            $t->timestamps();
            $t->index(['parent_id', 'position']);
        });
        Schema::create('brands', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120)->unique();
            $t->string('slug', 140)->unique();
            $t->text('description')->nullable();
            $t->string('logo_path')->nullable();
            $t->boolean('is_featured')->default(false);
            $t->boolean('is_visible')->default(true);
            $t->timestamps();
        });
        Schema::create('attributes', function (Blueprint $t) {
            $t->id();
            $t->string('code', 60)->unique();
            $t->string('name', 80);
            $t->jsonb('i18n')->default('{}');
            $t->string('type', 20)->default('text'); // text | number
            $t->string('unit', 20)->nullable();
            $t->boolean('is_variant')->default(false); // chosen per variant (thickness) or fixed on the product (grade)
            $t->boolean('is_filterable')->default(true);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('attribute_category', function (Blueprint $t) {
            $t->foreignId('attribute_id')->constrained()->cascadeOnDelete();
            $t->foreignId('category_id')->constrained()->cascadeOnDelete();
            $t->primary(['attribute_id', 'category_id']);
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('category_id')->constrained()->restrictOnDelete();
            $t->foreignId('brand_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('name', 180);
            $t->jsonb('i18n')->default('{}');
            $t->string('slug', 200)->unique();
            $t->string('summary', 300)->nullable();
            $t->text('description')->nullable();
            $t->string('status', 20)->default('draft')->index(); // draft | published | unpublished | hidden
            $t->timestamp('published_at')->nullable()->index(); // a future date means scheduled
            $t->boolean('is_featured')->default(false);
            $t->boolean('show_when_out_of_stock')->default(true);
            $t->boolean('allow_custom_size')->default(false);
            $t->string('base_unit', 20)->default('piece');
            $t->string('hsn_code', 10)->nullable();
            $t->decimal('gst_rate', 5, 2)->default(18);
            $t->string('swatch', 9)->nullable(); // colour used when drawing material art
            $t->string('meta_title', 180)->nullable();
            $t->string('meta_description', 300)->nullable();
            $t->text('search_text')->nullable();
            $t->decimal('min_price', 12, 2)->nullable()->index(); // denormalised retail price for sorting
            $t->unsignedInteger('sales_count')->default(0)->index();
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['category_id', 'status']);
            $t->index(['brand_id', 'status']);
        });
        DB::statement('CREATE INDEX products_search_trgm ON products USING gin (search_text gin_trgm_ops)');

        Schema::create('product_attribute_values', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $t->string('value', 160);
            $t->unique(['product_id', 'attribute_id']);
            $t->index(['attribute_id', 'value']);
        });
        Schema::create('product_variants', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->string('sku', 60)->unique();
            $t->string('barcode', 60)->nullable()->unique();
            $t->string('label', 180);
            $t->string('description', 500)->nullable();
            // Selling prices include GST. cost_price is before GST, because input tax is claimed back.
            $t->decimal('mrp', 12, 2);
            $t->decimal('price', 12, 2);
            $t->decimal('wholesale_price', 12, 2)->nullable();
            $t->decimal('cost_price', 12, 2)->default(0);
            $t->decimal('wholesale_moq', 14, 3)->default(1);
            $t->decimal('area_sqft', 10, 3)->nullable(); // per base unit
            $t->decimal('weight_kg', 10, 3)->nullable();
            $t->decimal('low_stock_threshold', 14, 3)->default(0);
            $t->unsignedSmallInteger('lead_time_days')->default(7);
            $t->boolean('is_active')->default(true);
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['product_id', 'position']);
        });
        DB::statement('ALTER TABLE product_variants ADD CONSTRAINT variant_prices_chk CHECK (mrp >= 0 AND price >= 0 AND price <= mrp AND cost_price >= 0 AND (wholesale_price IS NULL OR wholesale_price >= 0))');

        Schema::create('variant_attribute_values', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->foreignId('attribute_id')->constrained()->restrictOnDelete();
            $t->string('value', 160);
            $t->unique(['variant_id', 'attribute_id']);
            $t->index(['attribute_id', 'value']);
        });
        // Extra selling units, e.g. a 25 kg box of nails (factor 25) or a bundle of 10 sheets (factor 10).
        Schema::create('variant_units', function (Blueprint $t) {
            $t->id();
            $t->foreignId('variant_id')->constrained('product_variants')->cascadeOnDelete();
            $t->string('unit', 20);
            $t->decimal('factor', 14, 3);
            $t->decimal('price', 12, 2)->nullable(); // null = base price x factor
            $t->unique(['variant_id', 'unit']);
        });
        DB::statement('ALTER TABLE variant_units ADD CONSTRAINT unit_factor_chk CHECK (factor > 0)');

        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $t->string('path');
            $t->string('alt')->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->timestamps();
        });
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('rating');
            $t->string('title', 120)->nullable();
            $t->text('body')->nullable();
            $t->boolean('is_verified_purchase')->default(false);
            $t->string('status', 20)->default('pending')->index(); // pending | approved | rejected
            $t->timestamps();
            $t->unique(['product_id', 'user_id']);
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT rating_chk CHECK (rating BETWEEN 1 AND 5)');
        Schema::create('banners', function (Blueprint $t) {
            $t->id();
            $t->string('title', 120);
            $t->string('subtitle', 240)->nullable();
            $t->jsonb('i18n')->default('{}');
            $t->string('link', 200)->nullable();
            $t->string('cta', 40)->nullable();
            $t->unsignedInteger('position')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamp('starts_at')->nullable();
            $t->timestamp('ends_at')->nullable();
            $t->timestamps();
        });
        Schema::create('search_logs', function (Blueprint $t) {
            $t->id();
            $t->string('term', 120)->index();
            $t->unsignedInteger('results');
            $t->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['search_logs', 'banners', 'reviews', 'product_images', 'variant_units', 'variant_attribute_values', 'product_variants', 'product_attribute_values', 'products', 'attribute_category', 'attributes', 'brands', 'categories'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
