<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
    }

    private function payload(array $o = []): array
    {
        $a = Attribute::pluck('id', 'code');

        return $o + ['category_id' => Category::where('slug', 'bwp-plywood')->value('id'), 'name' => 'Test BWP', 'i18n' => ['hi' => ['name' => 'टेस्ट प्लाई'], 'xx' => ['name' => 'no']], 'status' => 'published', 'base_unit' => 'sheet', 'gst_rate' => '18', 'attributes' => [$a['grade'] => 'BWP'],
            'variants' => [['sku' => 'T-12', 'mrp' => '2000', 'price' => '1800', 'cost_price' => '1100', 'attributes' => [$a['thickness'] => '12', $a['size'] => '8 × 4 ft']], ['sku' => 'T-18', 'mrp' => '3000', 'price' => '2600', 'attributes' => [$a['thickness'] => '18', $a['size'] => '8 × 4 ft'], 'units' => [['unit' => 'bundle', 'factor' => '10', 'price' => '25000']]]]];
    }

    public function test_product_with_variations_reaches_the_shop_and_is_searchable(): void
    {
        $this->actingAs($this->staff())->postJson('/api/v1/admin/products', $this->payload())->assertOk()->assertJsonPath('data.variants.0.label', '12 mm · 8 × 4 ft');
        $this->app['auth']->logout();
        $r = $this->getJson('/api/v1/products/test-bwp')->assertOk();
        $this->assertSame(['12', '18'], $r->json('product.axes.0.values'));
        $this->assertSame('25000.00', $r->json('product.variants.1.units.1.price'));
        $this->assertStringNotContainsString('cost', $r->getContent());
        foreach (['T-18', '18mm', '8x4', 'bwp 12 mm', 'टेस्ट', 'bwp plywod'] as $q) {
            $this->assertSame(1, $this->getJson('/api/v1/products?q='.urlencode($q))->json('meta.total'), $q);
        }
        $this->assertSame(0, $this->getJson('/api/v1/products?q=zzqqxx')->json('meta.total'));
        $this->assertSame(1, $this->getJson('/api/v1/products?attr[thickness]=18|25&category=plywood')->json('meta.total'));
        $this->assertSame(0, $this->getJson('/api/v1/products?attr[thickness]=25')->json('meta.total'));
        $this->assertSame('टेस्ट प्लाई', $this->getJson('/api/v1/products/test-bwp', ['X-Locale' => 'hi'])->json('product.name'));
        $this->assertSame('प्लाईवुड', $this->getJson('/api/v1/bootstrap', ['X-Locale' => 'hi'])->json('categories.0.name'));
        $this->assertSame('ਪਲਾਈਵੁੱਡ', $this->getJson('/api/v1/bootstrap', ['X-Locale' => 'pa'])->json('categories.0.name'));
        $this->assertTrue(AuditLog::where('action', 'product.created')->exists());
    }

    public function test_drafts_scheduled_and_hidden_things_stay_private(): void
    {
        $this->variant([], ['slug' => 'draft', 'status' => 'draft']);
        $this->variant([], ['slug' => 'later', 'published_at' => now()->addDay()]);
        $this->variant(['is_active' => false], ['slug' => 'off']);
        $ok = $this->variant([], ['slug' => 'ok']);
        foreach (['draft', 'later', 'off'] as $s) {
            $this->getJson("/api/v1/products/$s")->assertNotFound();
        }
        $this->getJson('/api/v1/products/ok')->assertOk();
        $this->travel(2)->days();
        $this->getJson('/api/v1/products/later')->assertOk();
        Category::where('slug', 'plywood')->update(['is_visible' => false]); // hides everything beneath it
        $this->app->forgetScopedInstances();
        $this->getJson('/api/v1/products/ok')->assertNotFound();
        $this->addToCart($ok)->assertStatus(422);
    }

    public function test_validation_blocks_bad_prices_and_duplicate_skus(): void
    {
        $this->actingAs($this->staff());
        $p = $this->payload();
        $p['variants'][0]['price'] = '2500';
        $this->postJson('/api/v1/admin/products', $p)->assertStatus(422)->assertJsonValidationErrorFor('variants.0.price');
        $this->postJson('/api/v1/admin/products', $this->payload())->assertOk();
        $this->postJson('/api/v1/admin/products', $this->payload(['name' => 'Other']))->assertStatus(422)->assertJsonValidationErrorFor('variants.0.sku');
    }

    public function test_a_variation_with_stock_cannot_be_removed(): void
    {
        $v = $this->variant();
        $a = $this->actingAs($this->staff())->getJson("/api/v1/admin/products/$v->product_id")->json('data');
        $a['variants'] = [['sku' => 'NEW-1', 'mrp' => '10', 'price' => '9']];
        $a['attributes'] = [];
        $this->putJson("/api/v1/admin/products/$v->product_id", $a)->assertStatus(409);
        $this->assertSame(1, Product::find($v->product_id)->variants()->count());
    }

    public function test_images_are_reencoded_and_scripts_refused(): void
    {
        Storage::fake('public');
        $v = $this->variant();
        $this->actingAs($this->staff());
        $r = $this->post("/api/v1/admin/products/$v->product_id/images", ['image' => UploadedFile::fake()->image('a.jpg', 2400, 1800)], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringEndsWith('.webp', $r->json('data.images.0.url'));
        $this->post("/api/v1/admin/products/$v->product_id/images", ['image' => UploadedFile::fake()->createWithContent('x.jpg', '<?php echo 1;')], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_import_is_all_or_nothing(): void
    {
        $this->actingAs($this->staff());
        $v = $this->variant(['sku' => 'OLD-1']);
        $csv = fn ($b) => ['file' => UploadedFile::fake()->createWithContent('p.csv', $b)];
        $head = "sku,product,category,brand,mrp,price,thickness,opening_stock\n";
        $this->post('/api/v1/admin/products/import', $csv($head."OLD-1,,,,1600,1200,,\nNEW-1,Imported Ply,BWP Plywood,New Brand,900,800,9,25\nBAD-1,X,No such category,,10,9,,\n"))->assertOk()->assertJsonPath('saved', false)->assertJsonPath('errors.0.row', 4);
        $this->assertSame('1180.00', $v->fresh()->price);
        $this->post('/api/v1/admin/products/import', $csv($head."OLD-1,,,,1600,1200,,\nNEW-1,Imported Ply,BWP Plywood,New Brand,900,800,9,25\n"))->assertJsonPath('saved', true)->assertJsonPath('created', 1)->assertJsonPath('updated', 1);
        $this->assertSame('1200.00', $v->fresh()->price);
        $new = \App\Models\ProductVariant::where('sku', 'NEW-1')->first();
        $this->assertSame(['9 mm', 'draft', 25.0], [$new->label, $new->product->status, $this->stock($new)[0]]);
    }

    public function test_every_simple_admin_screen_saves_and_lists(): void
    {
        $this->actingAs($this->staff());
        foreach (['brands' => ['name' => 'B'], 'attributes' => ['name' => 'A', 'code' => 'abc', 'type' => 'text', 'categories' => [Category::value('id')]], 'coupons' => ['code' => 'abc10', 'type' => 'percent', 'value' => '10', 'audience' => 'all'], 'promotions' => ['name' => 'P', 'type' => 'fixed', 'value' => '10', 'audience' => 'retail'],
            'price-tiers' => ['audience' => 'all', 'min_quantity' => '5', 'percent_off' => '2'], 'banners' => ['title' => 'T', 'link' => '/shop'], 'suppliers' => ['name' => 'S', 'payment_days' => 10], 'locations' => ['name' => 'L', 'code' => 'L2'], 'delivery-zones' => ['name' => 'Z', 'pincode_prefix' => '14', 'charge' => '100', 'days_min' => 1, 'days_max' => 2], 'price-lists' => ['name' => 'PL']] as $r => $d) {
            $id = $this->postJson("/api/v1/admin/$r", $d)->assertCreated()->json('data.id');
            $this->getJson("/api/v1/admin/$r")->assertOk()->assertJsonFragment(['id' => $id]);
            $this->putJson("/api/v1/admin/$r/$id", $d)->assertOk();
            $this->deleteJson("/api/v1/admin/$r/$id")->assertOk();
        }
        $this->postJson('/api/v1/admin/banners', ['title' => 'T', 'link' => '//evil.test'])->assertStatus(422);
    }
}
