<?php

namespace Database\Seeders;

use App\Domain\Cart\CartService;
use App\Domain\Catalogue\SearchIndex;
use App\Domain\Orders\CheckoutService;
use App\Domain\Orders\OrderWorkflow;
use App\Domain\Payments\PaymentService;
use App\Domain\Purchasing\PurchasingService;
use App\Models;
use App\Support\Gstin;
use App\Support\Num;
use App\Support\Settings;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * SAMPLE DATA FOR TRYING THE SYSTEM. Never run on the live shop: brands, prices, customers and orders here are invented.
 * Stock and orders are created through the real services, so ledgers, reservations and reports all add up.
 */
class DemoSeeder extends Seeder
{
    private array $attr;

    private int $seq = 0;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('DemoSeeder is blocked in production.');

            return;
        }
        $this->call(FoundationSeeder::class);
        Notification::fake();
        Queue::fake();
        mt_srand(7);
        $this->attr = Models\Attribute::pluck('id', 'code')->all();
        Settings::put(['announcement' => 'Sample catalogue: brands, prices and stock shown here are examples.', 'announcement_hi' => 'नमूना कैटलॉग: यहाँ दिखाए ब्रांड, दाम और स्टॉक केवल उदाहरण हैं।', 'announcement_pa' => 'ਨਮੂਨਾ ਕੈਟਾਲਾਗ: ਇੱਥੇ ਦਿਖਾਏ ਬ੍ਰਾਂਡ, ਭਾਅ ਅਤੇ ਸਟਾਕ ਸਿਰਫ਼ ਉਦਾਹਰਣ ਹਨ।']);
        Models\DeliveryZone::firstOrCreate(['pincode_prefix' => ''], ['name' => 'All areas (sample)', 'charge' => '650.00', 'free_above' => '25000.00', 'days_min' => 2, 'days_max' => 5]);

        $brand = [];
        foreach ([['Aranya Ply', 'Plywood in every grade, from site shuttering to marine'], ['Devdar Boards', 'Calibrated hardwood plywood'], ['Rangrez Surfaces', 'Laminates in solid, wood and textured finishes'], ['Loha Craft', 'Door and cabinet hardware'], ['Kasav Fittings', 'Channels, hinges and fasteners'], ['Jodi Bond', 'Adhesives, sealants and edge bands']] as [$n, $d]) {
            $brand[$n] = Models\Brand::create(['name' => $n, 'slug' => Str::slug($n), 'description' => $d, 'is_featured' => true])->id;
        }
        $this->catalogue($brand);

        Models\Promotion::create(['name' => 'Monsoon-ready marine', 'type' => 'percent', 'value' => 8, 'category_id' => $this->cat('marine-plywood'), 'audience' => 'retail']);
        Models\Promotion::create(['name' => 'Cabinet hardware week', 'type' => 'percent', 'value' => 12, 'category_id' => $this->cat('cabinet-handles'), 'audience' => 'retail']);
        Models\PriceTier::create(['category_id' => $this->cat('plywood'), 'audience' => 'wholesale', 'min_quantity' => 50, 'percent_off' => 3]);
        Models\PriceTier::create(['category_id' => $this->cat('plywood'), 'audience' => 'wholesale', 'min_quantity' => 100, 'percent_off' => 5]);
        Models\PriceTier::create(['category_id' => $this->cat('laminates'), 'audience' => 'retail', 'min_quantity' => 20, 'percent_off' => 4]);
        Models\Coupon::create(['code' => 'WELCOME5', 'description' => '5% off your first order, up to ₹1,000', 'type' => 'percent', 'value' => 5, 'max_discount' => 1000, 'min_cart_value' => 2000, 'audience' => 'retail', 'per_customer_limit' => 1]);
        $this->people();
        $this->trade();
        $this->command?->info('Sample data ready. Sign-ins are listed in README.md');
    }

    private function cat(string $slug): int { return Models\Category::where('slug', $slug)->value('id'); }

    /** @param array $vs each [attributes, mrp, price, cost before GST, options] */
    private function product(string $cat, ?int $brand, string $name, string $hi, string $pa, string $summary, string $shi, string $spa, string $desc, array $attrs, array $vs, array $o = []): void
    {
        $p = Models\Product::create(['category_id' => $this->cat($cat), 'brand_id' => $brand, 'name' => $name, 'slug' => Str::slug($name), 'i18n' => ['hi' => ['name' => $hi, 'summary' => $shi], 'pa' => ['name' => $pa, 'summary' => $spa]], 'summary' => $summary, 'description' => $desc, 'status' => 'published', 'published_at' => now()->subDays(130 - 3 * ++$this->seq),
            'base_unit' => $o['unit'] ?? 'piece', 'hsn_code' => $o['hsn'] ?? '8302', 'gst_rate' => 18, 'swatch' => $o['swatch'] ?? null, 'is_featured' => $o['featured'] ?? false, 'allow_custom_size' => $o['custom'] ?? false]);
        foreach ($attrs as $c => $v) {
            $p->attributeValues()->create(['attribute_id' => $this->attr[$c], 'value' => $v]);
        }
        $defs = Models\Attribute::whereIn('id', $this->attr)->orderBy('position')->get()->keyBy('code');
        foreach ($vs as $n => [$a, $mrp, $price, $cost, $x]) {
            $label = collect($defs)->filter(fn ($d, $c) => isset($a[$c]))->map(fn ($d, $c) => trim($a[$c].' '.$d->unit))->implode(' · ');
            $v = $p->variants()->create(['sku' => sprintf('%s-%s', $o['sku'], $x['s'] ?? $n + 1), 'label' => $label ?: 'Standard', 'mrp' => $mrp, 'price' => $price, 'wholesale_price' => round($price * 0.9), 'cost_price' => $cost, 'wholesale_moq' => $o['moq'] ?? 10, 'area_sqft' => $x['area'] ?? null, 'weight_kg' => $x['kg'] ?? null, 'low_stock_threshold' => $o['low'] ?? 10, 'lead_time_days' => 7, 'position' => $n]);
            foreach ($a as $c => $val) {
                $v->attributeValues()->create(['attribute_id' => $this->attr[$c], 'value' => $val]);
            }
            foreach ($o['units'] ?? [] as $u) {
                $v->units()->create($u);
            }
        }
        SearchIndex::rebuild($p);
    }

    /** Plywood prices scale with thickness and area, the way the trade quotes them. */
    private function sheets(float $rate18, array $thick, array $sizes): array
    {
        $out = [];
        foreach ($sizes as $s) {
            [$l, $w] = array_map('intval', explode('×', $s));
            foreach ($thick as $t) {
                $area = $l * $w;
                $price = round($area * $rate18 * (0.22 + 0.78 * $t / 18) / 5) * 5;
                $out[] = [['thickness' => (string) $t, 'size' => "$l × $w ft"], ceil($price * 1.22 / 10) * 10, $price, round($price / 1.18 * 0.79, 2), ['s' => "$t-$l$w", 'area' => $area, 'kg' => round($area * 0.0929 * $t * 0.65, 1)]];
            }
        }

        return $out;
    }

    private function catalogue(array $b): void
    {
        $ply = ['unit' => 'sheet', 'hsn' => '4412', 'custom' => true, 'units' => [['unit' => 'bundle', 'factor' => 10]]];
        $A = $b['Aranya Ply'];
        $D = $b['Devdar Boards'];
        $R = $b['Rangrez Surfaces'];
        $L = $b['Loha Craft'];
        $K = $b['Kasav Fittings'];
        $J = $b['Jodi Bond'];
        $this->product('commercial-plywood', $A, 'Aranya Commercial Plywood', 'आरण्या कमर्शियल प्लाईवुड', 'ਆਰਣਿਆ ਕਮਰਸ਼ੀਅਲ ਪਲਾਈਵੁੱਡ', 'Everyday interior plywood for wardrobes, beds and partitions in dry rooms.', 'सूखे कमरों में अलमारी, पलंग और पार्टिशन के लिए रोज़मर्रा का इंटीरियर प्लाईवुड।', 'ਸੁੱਕੇ ਕਮਰਿਆਂ ਵਿੱਚ ਅਲਮਾਰੀ, ਪਲੰਘ ਅਤੇ ਪਾਰਟੀਸ਼ਨ ਲਈ ਰੋਜ਼ਾਨਾ ਵਰਤੋਂ ਦਾ ਇੰਟੀਰੀਅਰ ਪਲਾਈਵੁੱਡ।',
            "A dependable general-purpose sheet for dry interiors. The faces are sanded smooth, so laminate and veneer sit flat.\n\nUse it for wardrobes, bed boxes, shelving and office partitions. For kitchens, bathrooms or outside walls, choose a BWR or BWP grade.", ['grade' => 'MR', 'core' => 'Poplar and eucalyptus', 'standard' => 'IS 303'], $this->sheets(68, [6, 9, 12, 16, 18, 19, 25], ['8×4', '7×4', '6×4']), $ply + ['sku' => 'APC', 'featured' => true, 'swatch' => '#d8b98a']);
        $this->product('bwp-plywood', $A, 'Aranya BWP Plywood', 'आरण्या BWP प्लाईवुड', 'ਆਰਣਿਆ BWP ਪਲਾਈਵੁੱਡ', 'Boiling-water-proof sheets for kitchens, bathrooms and exterior doors.', 'रसोई, बाथरूम और बाहरी दरवाज़ों के लिए उबलते पानी में भी टिकने वाली शीट।', 'ਰਸੋਈ, ਬਾਥਰੂਮ ਅਤੇ ਬਾਹਰੀ ਦਰਵਾਜ਼ਿਆਂ ਲਈ ਉਬਲਦੇ ਪਾਣੀ ਵਿੱਚ ਵੀ ਟਿਕਣ ਵਾਲੀਆਂ ਸ਼ੀਟਾਂ।',
            "Bonded with phenolic resin, so the plies stay together through repeated wetting.\n\nThe right choice for under-sink cabinets, vanity units and exterior doors.", ['grade' => 'BWP', 'core' => 'Gurjan and eucalyptus', 'standard' => 'IS 710'], $this->sheets(118, [6, 9, 12, 16, 19, 25], ['8×4', '7×4']), $ply + ['sku' => 'APB', 'featured' => true, 'swatch' => '#b98456']);
        $this->product('marine-plywood', $A, 'Aranya Marine Plywood', 'आरण्या मरीन प्लाईवुड', 'ਆਰਣਿਆ ਮਰੀਨ ਪਲਾਈਵੁੱਡ', 'Our densest sheet, for constant damp and heavy loads.', 'लगातार नमी और भारी वज़न के लिए हमारी सबसे ठोस शीट।', 'ਲਗਾਤਾਰ ਸਿੱਲ੍ਹ ਅਤੇ ਭਾਰੇ ਵਜ਼ਨ ਲਈ ਸਾਡੀ ਸਭ ਤੋਂ ਠੋਸ ਸ਼ੀਟ।',
            "Selected hardwood veneers with very few core gaps, pressed with undiluted phenolic resin.\n\nMade for boats, cooling towers, terraces and kitchens that see a lot of water.", ['grade' => 'Marine', 'core' => 'Gurjan', 'standard' => 'IS 710'], $this->sheets(142, [6, 9, 12, 18, 25], ['8×4', '7×4']), $ply + ['sku' => 'APM', 'featured' => true, 'swatch' => '#9c6238']);
        $this->product('bwr-plywood', $D, 'Devdar BWR Plywood', 'देवदार BWR प्लाईवुड', 'ਦੇਵਦਾਰ BWR ਪਲਾਈਵੁੱਡ', 'Moisture-resistant sheets for modular kitchens and utility rooms.', 'मॉड्यूलर रसोई और यूटिलिटी कमरों के लिए नमी-रोधी शीट।', 'ਮਾਡਿਊਲਰ ਰਸੋਈ ਅਤੇ ਯੂਟਿਲਿਟੀ ਕਮਰਿਆਂ ਲਈ ਨਮੀ-ਰੋਧਕ ਸ਼ੀਟਾਂ।',
            "Handles kitchen steam and the occasional spill at a lower price than BWP. Calibrated to an even thickness, which modular carpentry depends on.", ['grade' => 'BWR', 'core' => 'Eucalyptus', 'standard' => 'IS 303'], $this->sheets(92, [6, 9, 12, 16, 18, 25], ['8×4', '7×4']), $ply + ['sku' => 'DBR', 'swatch' => '#c79b66']);
        $this->product('mr-grade-plywood', $D, 'Devdar MR Shuttering Ply', 'देवदार MR शटरिंग प्लाई', 'ਦੇਵਦਾਰ MR ਸ਼ਟਰਿੰਗ ਪਲਾਈ', 'Low-cost sheets for packing, backing panels and short-term site work.', 'पैकिंग, बैक पैनल और साइट के अस्थायी काम के लिए किफ़ायती शीट।', 'ਪੈਕਿੰਗ, ਬੈਕ ਪੈਨਲ ਅਤੇ ਸਾਈਟ ਦੇ ਆਰਜ਼ੀ ਕੰਮ ਲਈ ਸਸਤੀਆਂ ਸ਼ੀਟਾਂ।', "For jobs where strength matters more than looks: packing cases, wardrobe backs and temporary partitions.", ['grade' => 'MR', 'core' => 'Mixed hardwood', 'standard' => 'IS 303'], $this->sheets(54, [6, 9, 12, 18], ['8×4']), $ply + ['sku' => 'DMR', 'swatch' => '#cfb08a']);
        $this->product('hardwood-plywood', $D, 'Devdar Hardwood Calibrated Ply', 'देवदार हार्डवुड कैलिब्रेटेड प्लाई', 'ਦੇਵਦਾਰ ਹਾਰਡਵੁੱਡ ਕੈਲੀਬ੍ਰੇਟਿਡ ਪਲਾਈ', 'Heavy hardwood core that holds screws and hinges firmly.', 'भारी हार्डवुड कोर जो पेंच और कब्ज़ों को मज़बूती से पकड़ता है।', 'ਭਾਰੀ ਹਾਰਡਵੁੱਡ ਕੋਰ ਜੋ ਪੇਚ ਅਤੇ ਕਬਜ਼ਿਆਂ ਨੂੰ ਮਜ਼ਬੂਤੀ ਨਾਲ ਫੜਦਾ ਹੈ।', "A full hardwood core for doors, bed frames and shutters that carry weight. Screws bite well, even close to the edge.", ['grade' => 'BWR', 'core' => 'Hardwood', 'standard' => 'IS 303'], $this->sheets(104, [12, 16, 18, 25], ['8×4', '6×4']), $ply + ['sku' => 'DHC', 'swatch' => '#a9754a']);
        $this->product('flexible-plywood', $A, 'Aranya Flexi Ply', 'आरण्या फ्लेक्सी प्लाई', 'ਆਰਣਿਆ ਫਲੈਕਸੀ ਪਲਾਈ', 'Bends by hand for curved counters, pillars and headboards.', 'गोल काउंटर, खंभे और हेडबोर्ड के लिए हाथ से मुड़ने वाली प्लाई।', 'ਗੋਲ ਕਾਊਂਟਰ, ਥੰਮ੍ਹ ਅਤੇ ਹੈੱਡਬੋਰਡ ਲਈ ਹੱਥ ਨਾਲ ਮੁੜਨ ਵਾਲੀ ਪਲਾਈ।', "Built with the grain running one way so it rolls easily. Layer two or three sheets with adhesive to lock the curve.", ['grade' => 'MR', 'core' => 'Ceiba'], $this->sheets(150, [6, 9], ['8×4']), $ply + ['sku' => 'AFX', 'swatch' => '#dcc39b', 'low' => 6]);
        $this->product('decorative-plywood', $D, 'Devdar Teak Veneer Ply', 'देवदार टीक वीनियर प्लाई', 'ਦੇਵਦਾਰ ਟੀਕ ਵੀਨੀਅਰ ਪਲਾਈ', 'Real teak face on a stable core, ready to polish.', 'स्थिर कोर पर असली टीक की परत, पॉलिश के लिए तैयार।', 'ਸਥਿਰ ਕੋਰ ਉੱਤੇ ਅਸਲੀ ਟੀਕ ਦੀ ਪਰਤ, ਪਾਲਿਸ਼ ਲਈ ਤਿਆਰ।', "A natural teak veneer face for doors, panelling and furniture that will be polished rather than laminated. Grain varies from sheet to sheet, as real wood does.", ['grade' => 'Decorative', 'core' => 'Hardwood'], $this->sheets(205, [6, 12, 18], ['8×4']), $ply + ['sku' => 'DTV', 'featured' => true, 'swatch' => '#a86b34', 'low' => 6]);

        $lam = ['unit' => 'sheet', 'hsn' => '4823', 'units' => [['unit' => 'box', 'factor' => 25]]];
        foreach ([['high-gloss-laminates', 'Gulmohar Red', 'गुलमोहर रेड', 'ਗੁਲਮੋਹਰ ਰੈੱਡ', 'High gloss', 'RG-2104', '#a3262a', 1180], ['matte-laminates', 'Slate Grey', 'स्लेट ग्रे', 'ਸਲੇਟ ਗ੍ਰੇ', 'Matte', 'RM-3310', '#5d6468', 980], ['textured-laminates', 'Jute Weave', 'जूट वीव', 'ਜੂਟ ਵੀਵ', 'Textured', 'RT-4127', '#b8a27c', 1240], ['decorative-laminates', 'Makrana Marble', 'मकराना मार्बल', 'ਮਕਰਾਣਾ ਮਾਰਬਲ', 'Marble', 'RD-5203', '#e4e0d8', 1390],
            ['solid-color-laminates', 'Peacock Blue', 'पीकॉक ब्लू', 'ਪੀਕੌਕ ਬਲੂ', 'Suede', 'RS-1188', '#1f5a72', 890], ['solid-color-laminates', 'Frosty White', 'फ्रॉस्टी व्हाइट', 'ਫਰੌਸਟੀ ਵ੍ਹਾਈਟ', 'Suede', 'RS-1101', '#f1efe9', 840], ['wooden-finish-laminates', 'Sheesham Dark', 'शीशम डार्क', 'ਸ਼ੀਸ਼ਮ ਡਾਰਕ', 'Wood grain', 'RW-6045', '#5a3825', 1120], ['wooden-finish-laminates', 'Himalayan Oak', 'हिमालयन ओक', 'ਹਿਮਾਲੀਅਨ ਓਕ', 'Wood grain', 'RW-6012', '#c39a68', 1090]] as [$c, $n, $h, $p, $fin, $no, $sw, $pr]) {
            $wood = $fin === 'Wood grain';
            $this->product($c, $R, "Rangrez $n Laminate", "रंगरेज़ $h लैमिनेट", "ਰੰਗਰੇਜ਼ $p ਲੈਮੀਨੇਟ", ($wood ? 'Printed wood grain' : "$fin finish").' for shutters, wardrobes and wall panels.', 'शटर, अलमारी और दीवार के पैनल के लिए।', 'ਸ਼ਟਰ, ਅਲਮਾਰੀ ਅਤੇ ਕੰਧ ਦੇ ਪੈਨਲਾਂ ਲਈ।', "Design $no in a ".strtolower($fin)." finish.\n\nUse 1 mm on shutters, doors and table tops. Use 0.8 mm on vertical surfaces that see less wear. Order all the sheets for one room together, because shades can differ slightly between batches.",
                ['finish' => $fin, 'design_no' => $no], [[['thickness' => '0.8', 'size' => '8 × 4 ft'], round($pr * 0.96, -1), round($pr * 0.78, -1), round($pr * 0.78 / 1.18 * 0.72, 2), ['s' => '08', 'area' => 32, 'kg' => 3.4]], [['thickness' => '1', 'size' => '8 × 4 ft'], round($pr * 1.22, -1), $pr, round($pr / 1.18 * 0.72, 2), ['s' => '10', 'area' => 32, 'kg' => 4.2]]], $lam + ['sku' => str_replace('-', '', $no), 'swatch' => $sw, 'featured' => in_array($n, ['Peacock Blue', 'Himalayan Oak']), 'low' => 8]);
        }

        $hw = fn ($p) => [round($p * 1.3, -1), $p, round($p / 1.18 * 0.62, 2)];
        $this->product('door-handles', $L, 'Loha Craft Mortise Lever Handle', 'लोहा क्राफ्ट मॉर्टिस लीवर हैंडल', 'ਲੋਹਾ ਕਰਾਫਟ ਮੌਰਟਿਸ ਲੀਵਰ ਹੈਂਡਲ', 'Lever handle pair for main and bedroom doors.', 'मुख्य और बेडरूम के दरवाज़ों के लिए लीवर हैंडल की जोड़ी।', 'ਮੁੱਖ ਅਤੇ ਬੈੱਡਰੂਮ ਦੇ ਦਰਵਾਜ਼ਿਆਂ ਲਈ ਲੀਵਰ ਹੈਂਡਲ ਦੀ ਜੋੜੀ।', "Solid lever with a spring return and concealed screws. Sold as a pair with fixing screws.", ['material' => 'Zinc alloy', 'finish' => 'Satin', 'type' => 'Lever'], [[['size' => '200 mm', 'color' => 'Antique brass'], ...$hw(1450), []], [['size' => '200 mm', 'color' => 'Satin nickel'], ...$hw(1390), []], [['size' => '250 mm', 'color' => 'Antique brass'], ...$hw(1690), []], [['size' => '250 mm', 'color' => 'Satin nickel'], ...$hw(1620), []]], ['sku' => 'LMH', 'featured' => true, 'low' => 6]);
        $this->product('door-locks', $L, 'Loha Craft Cylinder Mortise Lock', 'लोहा क्राफ्ट सिलेंडर मॉर्टिस लॉक', 'ਲੋਹਾ ਕਰਾਫਟ ਸਿਲੰਡਰ ਮੌਰਟਿਸ ਲੌਕ', 'Three-bolt mortise lock with a brass cylinder and three keys.', 'पीतल के सिलेंडर और तीन चाबियों वाला तीन-बोल्ट मॉर्टिस लॉक।', 'ਪਿੱਤਲ ਦੇ ਸਿਲੰਡਰ ਅਤੇ ਤਿੰਨ ਚਾਬੀਆਂ ਵਾਲਾ ਤਿੰਨ-ਬੋਲਟ ਮੌਰਟਿਸ ਲੌਕ।', "Three-bolt deadlock for main doors 32 mm and thicker. Comes with three keys, strike plate and screws.", ['material' => 'Brass and steel', 'type' => 'Mortise, 3 bolt'], [[['size' => '60 mm'], ...$hw(1240), []], [['size' => '70 mm'], ...$hw(1380), []]], ['sku' => 'LCL', 'hsn' => '8301', 'low' => 6]);
        $this->product('hinges', $K, 'Kasav Soft-Close Cabinet Hinge', 'कसाव सॉफ्ट-क्लोज़ कैबिनेट कब्ज़ा', 'ਕਸਾਵ ਸਾਫਟ-ਕਲੋਜ਼ ਕੈਬਿਨੇਟ ਕਬਜ਼ਾ', 'Clip-on hydraulic hinge for kitchen and wardrobe shutters.', 'रसोई और अलमारी के शटर के लिए क्लिप-ऑन हाइड्रोलिक कब्ज़ा।', 'ਰਸੋਈ ਅਤੇ ਅਲਮਾਰੀ ਦੇ ਸ਼ਟਰਾਂ ਲਈ ਕਲਿੱਪ-ਔਨ ਹਾਈਡ੍ਰੌਲਿਕ ਕਬਜ਼ਾ।', "Closes gently without a slam. Clip-on mounting lets you take the shutter off without unscrewing it. Sold per pair.\n\nChoose 0 crank for full overlay, 8 crank for half overlay and 16 crank for inset shutters.", ['material' => 'Cold-rolled steel', 'finish' => 'Nickel', 'type' => 'Hydraulic'], [[['size' => '0 crank'], ...$hw(190), []], [['size' => '8 crank'], ...$hw(195), []], [['size' => '16 crank'], ...$hw(200), []]], ['sku' => 'KSH', 'moq' => 50, 'low' => 40, 'units' => [['unit' => 'box', 'factor' => 50]]]);
        $this->product('tower-bolts', $L, 'Loha Craft Tower Bolt', 'लोहा क्राफ्ट टावर बोल्ट', 'ਲੋਹਾ ਕਰਾਫਟ ਟਾਵਰ ਬੋਲਟ', 'Heavy tower bolt for doors and windows.', 'दरवाज़ों और खिड़कियों के लिए मज़बूत टावर बोल्ट।', 'ਦਰਵਾਜ਼ਿਆਂ ਅਤੇ ਖਿੜਕੀਆਂ ਲਈ ਮਜ਼ਬੂਤ ਟਾਵਰ ਬੋਲਟ।', "10 mm rod in a one-piece barrel. Screws included.", ['material' => 'Stainless steel', 'finish' => 'Satin'], [[['length' => '4 in'], ...$hw(120), []], [['length' => '6 in'], ...$hw(150), []], [['length' => '8 in'], ...$hw(190), []], [['length' => '12 in'], ...$hw(260), []]], ['sku' => 'LTB', 'moq' => 24, 'low' => 20]);
        $this->product('cabinet-handles', $L, 'Loha Craft Edge Profile Handle', 'लोहा क्राफ्ट एज प्रोफ़ाइल हैंडल', 'ਲੋਹਾ ਕਰਾਫਟ ਐੱਜ ਪ੍ਰੋਫਾਈਲ ਹੈਂਡਲ', 'Slim handle for drawers and kitchen shutters.', 'दराज़ और रसोई के शटर के लिए पतला हैंडल।', 'ਦਰਾਜ਼ਾਂ ਅਤੇ ਰਸੋਈ ਦੇ ਸ਼ਟਰਾਂ ਲਈ ਪਤਲਾ ਹੈਂਡਲ।', "Screws to the back edge of the shutter so only a slim lip shows from the front.", ['material' => 'Aluminium', 'finish' => 'Anodised'], [[['size' => '150 mm', 'color' => 'Black'], ...$hw(145), []], [['size' => '150 mm', 'color' => 'Brushed gold'], ...$hw(165), []], [['size' => '300 mm', 'color' => 'Black'], ...$hw(240), []], [['size' => '300 mm', 'color' => 'Brushed gold'], ...$hw(270), []]], ['sku' => 'LEP', 'moq' => 30, 'low' => 20, 'featured' => true]);
        $this->product('drawer-channels', $K, 'Kasav Telescopic Drawer Channel', 'कसाव टेलिस्कोपिक ड्रॉअर चैनल', 'ਕਸਾਵ ਟੈਲੀਸਕੋਪਿਕ ਦਰਾਜ਼ ਚੈਨਲ', 'Full-extension ball-bearing channel, sold per pair.', 'पूरी खुलने वाली बॉल-बेयरिंग चैनल, प्रति जोड़ी।', 'ਪੂਰੀ ਖੁੱਲ੍ਹਣ ਵਾਲੀ ਬਾਲ-ਬੇਅਰਿੰਗ ਚੈਨਲ, ਪ੍ਰਤੀ ਜੋੜੀ।', "45 mm channel rated for 35 kg per pair. The drawer pulls right out, so you can reach the back.", ['material' => 'Steel', 'finish' => 'Zinc plated', 'type' => 'Ball bearing'], [[['length' => '14 in'], ...$hw(330), []], [['length' => '18 in'], ...$hw(390), []], [['length' => '20 in'], ...$hw(430), []], [['length' => '22 in'], ...$hw(470), []]], ['sku' => 'KDC', 'moq' => 20, 'low' => 15]);
        $this->product('furniture-fittings', $K, 'Kasav Minifix Connector Set', 'कसाव मिनीफिक्स कनेक्टर सेट', 'ਕਸਾਵ ਮਿਨੀਫਿਕਸ ਕਨੈਕਟਰ ਸੈੱਟ', 'Knock-down joint fittings for flat-pack furniture.', 'खुलने-जुड़ने वाले फर्नीचर के लिए जोड़ की फिटिंग।', 'ਖੁੱਲ੍ਹਣ-ਜੁੜਨ ਵਾਲੇ ਫਰਨੀਚਰ ਲਈ ਜੋੜ ਦੀ ਫਿਟਿੰਗ।', "Cam, bolt and dowel for joints that come apart and go back together. For 16 to 18 mm boards.", ['material' => 'Zinc alloy', 'type' => 'Cam lock'], [[['size' => '15 mm cam'], ...$hw(18), []]], ['sku' => 'KMX', 'unit' => 'piece', 'moq' => 200, 'low' => 200, 'units' => [['unit' => 'packet', 'factor' => 100, 'price' => 1600]]]);
        $this->product('curtain-rods', $L, 'Loha Craft Curtain Rod', 'लोहा क्राफ्ट पर्दे की रॉड', 'ਲੋਹਾ ਕਰਾਫਟ ਪਰਦੇ ਦੀ ਰੌਡ', '25 mm steel rod for windows and doors.', 'खिड़कियों और दरवाज़ों के लिए 25 mm स्टील रॉड।', 'ਖਿੜਕੀਆਂ ਅਤੇ ਦਰਵਾਜ਼ਿਆਂ ਲਈ 25 mm ਸਟੀਲ ਰੌਡ।', "25 mm rod that stays straight across wide windows. Brackets and finials are sold separately.", ['material' => 'Steel', 'finish' => 'Powder coated'], [[['length' => '4 ft', 'color' => 'Black'], ...$hw(290), []], [['length' => '6 ft', 'color' => 'Black'], ...$hw(420), []], [['length' => '8 ft', 'color' => 'Black'], ...$hw(560), []], [['length' => '6 ft', 'color' => 'Antique brass'], ...$hw(480), []]], ['sku' => 'LCR', 'hsn' => '7306', 'moq' => 12, 'low' => 10]);
        $this->product('aluminium-profiles', $K, 'Kasav Aluminium T Profile', 'कसाव एल्युमिनियम T प्रोफ़ाइल', 'ਕਸਾਵ ਐਲੂਮੀਨੀਅਮ T ਪ੍ਰੋਫਾਈਲ', 'Finishing strip for joints between panels and tiles.', 'पैनल और टाइल के जोड़ों के लिए फिनिशिंग पट्टी।', 'ਪੈਨਲਾਂ ਅਤੇ ਟਾਈਲਾਂ ਦੇ ਜੋੜਾਂ ਲਈ ਫਿਨਿਸ਼ਿੰਗ ਪੱਟੀ।', "Hides the gap where two panels meet. Press into adhesive; no screws show.", ['material' => 'Aluminium', 'finish' => 'Anodised'], [[['size' => '8 mm', 'length' => '8 ft', 'color' => 'Silver'], ...$hw(210), []], [['size' => '12 mm', 'length' => '8 ft', 'color' => 'Silver'], ...$hw(260), []], [['size' => '12 mm', 'length' => '8 ft', 'color' => 'Gold'], ...$hw(290), []]], ['sku' => 'KTP', 'hsn' => '7604', 'moq' => 20, 'low' => 12]);
        $this->product('common-nails', $K, 'Kasav Wire Nails', 'कसाव तार वाली कील', 'ਕਸਾਵ ਤਾਰ ਵਾਲੇ ਕਿੱਲ', 'Bright steel nails, sold by the kilo or the 25 kg box.', 'चमकदार स्टील की कील, किलो या 25 किलो के डिब्बे में।', 'ਚਮਕਦਾਰ ਸਟੀਲ ਦੇ ਕਿੱਲ, ਕਿਲੋ ਜਾਂ 25 ਕਿਲੋ ਦੇ ਡੱਬੇ ਵਿੱਚ।', "Diamond-point wire nails for carpentry and site work.", ['material' => 'Mild steel'], [[['length' => '1 in', 'gauge' => '16'], ...$hw(118), []], [['length' => '1.5 in', 'gauge' => '14'], ...$hw(110), []], [['length' => '2 in', 'gauge' => '12'], ...$hw(104), []], [['length' => '3 in', 'gauge' => '10'], ...$hw(102), []]], ['sku' => 'KWN', 'unit' => 'kg', 'hsn' => '7317', 'moq' => 25, 'low' => 50, 'units' => [['unit' => 'box', 'factor' => 25]]]);
        $this->product('screws', $K, 'Kasav Drywall Screws', 'कसाव ड्राईवॉल पेंच', 'ਕਸਾਵ ਡ੍ਰਾਈਵਾਲ ਪੇਚ', 'Black phosphate screws for plywood and gypsum board.', 'प्लाईवुड और जिप्सम बोर्ड के लिए काले फॉस्फेट पेंच।', 'ਪਲਾਈਵੁੱਡ ਅਤੇ ਜਿਪਸਮ ਬੋਰਡ ਲਈ ਕਾਲੇ ਫਾਸਫੇਟ ਪੇਚ।', "Sharp-point screws with a fine thread that will not split plywood edges. Fits a PH2 bit.", ['material' => 'Carbon steel'], [[['length' => '19 mm', 'pack' => '500 pcs'], ...$hw(260), []], [['length' => '25 mm', 'pack' => '500 pcs'], ...$hw(290), []], [['length' => '38 mm', 'pack' => '500 pcs'], ...$hw(380), []], [['length' => '50 mm', 'pack' => '250 pcs'], ...$hw(270), []]], ['sku' => 'KDS', 'unit' => 'packet', 'hsn' => '7318', 'moq' => 20, 'low' => 20]);
        $this->product('wall-plugs', $K, 'Kasav Nylon Wall Plugs', 'कसाव नायलॉन वॉल प्लग', 'ਕਸਾਵ ਨਾਈਲੋਨ ਵਾਲ ਪਲੱਗ', 'Grips in brick, block and concrete.', 'ईंट, ब्लॉक और कंक्रीट में पकड़ बनाने वाला।', 'ਇੱਟ, ਬਲਾਕ ਅਤੇ ਕੰਕਰੀਟ ਵਿੱਚ ਪਕੜ ਬਣਾਉਣ ਵਾਲਾ।', "Nylon plugs that spread as the screw goes in. Use a drill bit the same size as the plug.", ['material' => 'Nylon'], [[['length' => '6 mm', 'pack' => '100 pcs'], ...$hw(75), []], [['length' => '8 mm', 'pack' => '100 pcs'], ...$hw(105), []]], ['sku' => 'KWP', 'unit' => 'packet', 'hsn' => '3925', 'moq' => 25, 'low' => 20]);
        $this->product('wood-adhesives', $J, 'Jodi Bond Wood Adhesive', 'जोड़ी बॉन्ड वुड एडहेसिव', 'ਜੋੜੀ ਬੌਂਡ ਵੁੱਡ ਐਡਹੈਸਿਵ', 'White carpentry glue for laminate, veneer and joints.', 'लैमिनेट, वीनियर और जोड़ों के लिए सफ़ेद बढ़ईगीरी गोंद।', 'ਲੈਮੀਨੇਟ, ਵੀਨੀਅਰ ਅਤੇ ਜੋੜਾਂ ਲਈ ਚਿੱਟੀ ਗੂੰਦ।', "Water-based adhesive that dries clear. Clamp or weight the joint overnight for full strength. Covers about 50 to 60 sq ft per kg on laminate.", ['type' => 'PVA'], [[['pack' => '1 kg'], ...$hw(265), []], [['pack' => '5 kg'], ...$hw(1220), []], [['pack' => '20 kg'], ...$hw(4550), []]], ['sku' => 'JWA', 'hsn' => '3506', 'moq' => 10, 'low' => 10, 'featured' => true]);
        $this->product('sealants', $J, 'Jodi Bond Silicone Sealant', 'जोड़ी बॉन्ड सिलिकॉन सीलेंट', 'ਜੋੜੀ ਬੌਂਡ ਸਿਲੀਕੋਨ ਸੀਲੈਂਟ', 'Waterproof sealant for sinks, counters and glass.', 'सिंक, काउंटर और काँच के लिए वाटरप्रूफ सीलेंट।', 'ਸਿੰਕ, ਕਾਊਂਟਰ ਅਤੇ ਕੱਚ ਲਈ ਵਾਟਰਪਰੂਫ਼ ਸੀਲੈਂਟ।', "Stays flexible after curing and resists mould. Use with a standard cartridge gun.", ['type' => 'Acetoxy silicone'], [[['pack' => '280 ml', 'color' => 'Clear'], ...$hw(215), []], [['pack' => '280 ml', 'color' => 'White'], ...$hw(215), []]], ['sku' => 'JSS', 'hsn' => '3214', 'moq' => 12, 'low' => 12]);
        $this->product('edge-bands', $J, 'Jodi Bond PVC Edge Band', 'जोड़ी बॉन्ड PVC एज बैंड', 'ਜੋੜੀ ਬੌਂਡ PVC ਐੱਜ ਬੈਂਡ', 'Finishes cut plywood edges, in a 50 m roll.', 'कटे प्लाईवुड के किनारों की फिनिशिंग के लिए, 50 मीटर का रोल।', 'ਕੱਟੇ ਪਲਾਈਵੁੱਡ ਦੇ ਕਿਨਾਰਿਆਂ ਦੀ ਫਿਨਿਸ਼ਿੰਗ ਲਈ, 50 ਮੀਟਰ ਦਾ ਰੋਲ।', "Matches common laminate shades. Apply with edge-band adhesive or a machine.", ['type' => 'PVC'], [[['size' => '22 mm × 50 m', 'color' => 'White'], ...$hw(390), []], [['size' => '22 mm × 50 m', 'color' => 'Oak'], ...$hw(420), []], [['size' => '22 mm × 50 m', 'color' => 'Dark walnut'], ...$hw(420), []]], ['sku' => 'JEB', 'hsn' => '3920', 'moq' => 10, 'low' => 8]);
    }

    private function people(): void
    {
        $role = Models\Role::pluck('id', 'slug');
        foreach ([['Store Owner', 'owner@demo.test', 'super-admin'], ['Inventory Desk', 'inventory@demo.test', 'inventory-manager'], ['Accounts Desk', 'accounts@demo.test', 'accountant']] as [$n, $e, $r]) {
            Models\User::create(['name' => $n, 'email' => $e, 'password' => 'Demo-pass-2026', 'is_staff' => true, 'email_verified_at' => now()])->roles()->attach($role[$r]);
        }
        $list = Models\PriceList::create(['name' => 'Preferred dealer', 'description' => 'Agreed rates for the sample dealer account']);
        foreach (Models\ProductVariant::where('sku', 'like', 'APC-%')->get() as $v) {
            $list->items()->create(['variant_id' => $v->id, 'price' => round((float) $v->price * 0.86)]);
        }
        $g = fn ($x) => $x.Gstin::checkChar($x);
        foreach ([['Asha Verma', 'asha@demo.test', null], ['Harpreet Interiors', 'harpreet@demo.test', ['Harpreet Interiors', $g('03AAAAA0000A1Z'), 'approved', 200000, 30, null]], ['Gupta Timber Store', 'gupta@demo.test', ['Gupta Timber Store', $g('07BBBBB1111B1Z'), 'approved', 500000, 45, $list->id]], ['Naya Ghar Contractors', 'nayaghar@demo.test', ['Naya Ghar Contractors', $g('06CCCCC2222C1Z'), 'pending', 0, 0, null]], ['Rohit Malhotra', 'rohit@demo.test', null], ['Simran Kaur', 'simran@demo.test', null]] as $n => [$name, $e, $b]) {
            $u = Models\User::create(['name' => $name, 'email' => $e, 'phone' => '98000000'.str_pad((string) (10 + $n), 2, '0', STR_PAD_LEFT), 'password' => 'Demo-pass-2026', 'email_verified_at' => now()]);
            $u->addresses()->create($this->address($u) + ['is_default' => true]);
            if ($b) {
                $u->business()->create(['legal_name' => $b[0], 'gstin' => $b[1], 'business_type' => $n === 1 ? 'interior_designer' : 'retailer', 'status' => $b[2], 'credit_limit' => $b[3], 'credit_days' => $b[4], 'price_list_id' => $b[5]]);
            }
        }
    }

    private function address(Models\User $u): array { return ['name' => $u->name, 'phone' => $u->phone, 'line1' => 'Plot '.(10 + $u->id).', Sample Road', 'line2' => null, 'city' => 'Sample City', 'state' => ['Punjab', 'Delhi', 'Haryana'][$u->id % 3], 'pincode' => '1'.str_pad((string) (40000 + $u->id), 5, '0', STR_PAD_LEFT)]; }

    private function trade(): void
    {
        $owner = Models\User::where('email', 'owner@demo.test')->first();
        $loc = Models\InventoryLocation::where('is_default', true)->first();
        $buy = app(PurchasingService::class);
        $real = now()->copy();
        $sup = Models\Supplier::create(['name' => 'Sample Ply Mills', 'contact_person' => 'Sales desk', 'phone' => '9800000101', 'payment_days' => 30]);
        $sup2 = Models\Supplier::create(['name' => 'Sample Hardware Traders', 'contact_person' => 'Sales desk', 'phone' => '9800000102', 'payment_days' => 21]);
        $big = fn (Models\ProductVariant $v) => $v->product->base_unit === 'sheet';
        $groups = Models\ProductVariant::with('product')->get()->groupBy(fn ($v) => $big($v) ? 'sheet' : 'other');
        Auth::setUser($owner);
        Carbon::setTestNow($real->copy()->subDays(100)->setTime(10, 0));
        foreach (['sheet' => $sup, 'other' => $sup2] as $k => $s) {
            $po = $buy->save(null, ['supplier_id' => $s->id, 'location_id' => $loc->id, 'items' => $groups[$k]->map(fn ($v) => ['variant_id' => $v->id, 'quantity' => (string) ((int) $v->low_stock_threshold * (preg_match('/^AP[CBM]-(12|18|19)-84/', $v->sku) ? mt_rand(9, 12) : mt_rand(2, 5))), 'unit_cost' => $v->cost_price, 'gst_rate' => '18'])->all()]);
            $buy->approve($po);
            $buy->receive($po, ['supplier_invoice_no' => 'S-'.mt_rand(1000, 9999), 'items' => $po->items->map(fn ($i) => ['variant_id' => $i->variant_id, 'accepted_quantity' => $i->quantity])->all()]);
        }
        Models\SupplierPayment::create(['supplier_id' => $sup->id, 'amount' => '250000.00', 'method' => 'bank_transfer', 'reference' => 'SAMPLE', 'paid_on' => now()->addDays(20)]);

        // Three months of orders through the real cart, checkout and dispatch code.
        $users = Models\User::where('is_staff', false)->get();
        $vars = Models\ProductVariant::with('product')->get();
        $popular = $vars->filter(fn ($v) => preg_match('/^(APC-(12|18)-84|APB-19-84|APM-18-84|JWA|KSH|KDC|RW|RS)/', $v->sku))->values();
        for ($day = 88; $day >= 0; $day--) {
            $orders = mt_rand(0, 100) < 62 ? mt_rand(1, 2) : 0;
            for ($k = 0; $k < $orders; $k++) {
                app()->forgetScopedInstances();
                $at = $real->copy()->subDays($day)->setTime(mt_rand(9, 17), mt_rand(0, 59));
                if ($at->gt($real)) {
                    continue;
                }
                Carbon::setTestNow($at);
                $u = $users->random()->fresh();
                Auth::setUser($u);
                $carts = app(CartService::class);
                $cart = $carts->current(true);
                $cart->items()->delete();
                foreach (range(1, mt_rand(1, 3)) as $_) {
                    $v = (mt_rand(0, 100) < 65 ? $popular : $vars)->random();
                    $q = $u->isWholesale() ? (int) min(30, max(2, $v->wholesale_moq)) : mt_rand(1, 4);
                    $cart->items()->updateOrCreate(['variant_id' => $v->id, 'unit' => $v->product->base_unit], ['quantity' => $q]);
                }
                $a = $this->address($u);
                $s = $carts->summary($cart, $u, $a['pincode']);
                $total = Num::money($s['total']);
                $method = $u->isWholesale() && mt_rand(0, 1) ? 'credit' : ((float) $total > 25000 ? 'bank_transfer' : ['cod', 'bank_transfer'][mt_rand(0, 1)]);
                try {
                    $o = app(CheckoutService::class)->place($cart, $u, ['idempotency_key' => (string) Str::uuid(), 'fulfilment' => 'delivery', 'payment_method' => $method, 'shipping_address' => $a, 'customer_name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'expected_total' => $total] + ($u->business ? ['gstin' => $u->business->gstin, 'business_name' => $u->business->legal_name] : []));
                } catch (\App\Support\BusinessException) {
                    continue; // out of stock or over the credit limit, as in real life
                }
                Auth::setUser($owner);
                if ($day < 1) {
                    continue;
                }
                $flow = app(OrderWorkflow::class);
                if (mt_rand(0, 100) < 6) {
                    $flow->cancel($o, 'Customer changed their mind');

                    continue;
                }
                $flow->move($o, 'confirmed');
                if ($day < 3) {
                    continue;
                }
                $flow->move($o->fresh(), 'packed');
                $flow->dispatch($o->fresh(), $o->items->pluck('base_quantity', 'id')->all(), ['vehicle_number' => 'SAMPLE']);
                if ($day < 5) {
                    continue;
                }
                Carbon::setTestNow($at->copy()->addDays(2));
                $flow->move($o->fresh(), 'delivered');
                if ($method !== 'credit' || $day > 40) {
                    app(PaymentService::class)->recordManual($o->fresh(), $method === 'cod' ? 'cash' : 'bank_transfer', Num::paise($o->grand_total), 'SAMPLE');
                }
            }
        }
        Carbon::setTestNow();
        Auth::logout();
        Models\Quotation::create(['number' => \App\Support\Sequence::monthly('QT'), 'access_token' => Str::random(48), 'user_id' => $users[1]->id, 'status' => 'requested', 'customer_name' => $users[1]->name, 'email' => $users[1]->email, 'phone' => $users[1]->phone, 'pincode' => '140010', 'message' => 'Need these cut to size for a wardrobe job.'])
            ->items()->createMany([['description' => 'BWP plywood 19 mm, cut to size', 'dimensions' => '2100 × 600 mm', 'quantity' => 12, 'unit' => 'piece'], ['variant_id' => Models\ProductVariant::where('sku', 'RW6012-10')->value('id'), 'description' => 'Rangrez Himalayan Oak Laminate 1 mm', 'quantity' => 14, 'unit' => 'sheet']]);
    }
}
