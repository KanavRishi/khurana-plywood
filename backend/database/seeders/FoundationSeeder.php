<?php

namespace Database\Seeders;

use App\Models\Attribute;
use App\Models\Category;
use App\Models\InventoryLocation;
use App\Models\Permission;
use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class FoundationSeeder extends Seeder
{
    // [name, hindi, punjabi, material, description, hi description, pa description, children]
    private const TREE = [
        ['Plywood', 'प्लाईवुड', 'ਪਲਾਈਵੁੱਡ', 'ply', 'Sheets for furniture, kitchens, partitions and site work, by grade, thickness and size.', 'फर्नीचर, रसोई, पार्टिशन और साइट के काम के लिए शीट: ग्रेड, मोटाई और साइज़ के अनुसार।', 'ਫਰਨੀਚਰ, ਰਸੋਈ, ਪਾਰਟੀਸ਼ਨ ਅਤੇ ਸਾਈਟ ਦੇ ਕੰਮ ਲਈ ਸ਼ੀਟਾਂ: ਗ੍ਰੇਡ, ਮੋਟਾਈ ਅਤੇ ਸਾਈਜ਼ ਮੁਤਾਬਕ।', [
            ['Commercial Plywood', 'कमर्शियल प्लाईवुड', 'ਕਮਰਸ਼ੀਅਲ ਪਲਾਈਵੁੱਡ'], ['BWP Plywood', 'BWP प्लाईवुड', 'BWP ਪਲਾਈਵੁੱਡ'], ['BWR Plywood', 'BWR प्लाईवुड', 'BWR ਪਲਾਈਵੁੱਡ'], ['Marine Plywood', 'मरीन प्लाईवुड', 'ਮਰੀਨ ਪਲਾਈਵੁੱਡ'],
            ['MR Grade Plywood', 'MR ग्रेड प्लाईवुड', 'MR ਗ੍ਰੇਡ ਪਲਾਈਵੁੱਡ'], ['Hardwood Plywood', 'हार्डवुड प्लाईवुड', 'ਹਾਰਡਵੁੱਡ ਪਲਾਈਵੁੱਡ'], ['Flexible Plywood', 'फ्लेक्सिबल प्लाईवुड', 'ਫਲੈਕਸੀਬਲ ਪਲਾਈਵੁੱਡ'], ['Decorative Plywood', 'डेकोरेटिव प्लाईवुड', 'ਡੈਕੋਰੇਟਿਵ ਪਲਾਈਵੁੱਡ']]],
        ['Laminates', 'लैमिनेट और सनमाइका', 'ਲੈਮੀਨੇਟ ਅਤੇ ਸਨਮਾਈਕਾ', 'laminate', 'Sunmica and decorative surfaces in gloss, matte, texture and wood finishes.', 'ग्लॉस, मैट, टेक्सचर और लकड़ी जैसी फिनिश में सनमाइका और सजावटी सतहें।', 'ਗਲੌਸ, ਮੈਟ, ਟੈਕਸਚਰ ਅਤੇ ਲੱਕੜ ਵਰਗੀ ਫਿਨਿਸ਼ ਵਿੱਚ ਸਨਮਾਈਕਾ ਅਤੇ ਸਜਾਵਟੀ ਸਤਹਾਂ।', [
            ['High Gloss Laminates', 'हाई ग्लॉस लैमिनेट', 'ਹਾਈ ਗਲੌਸ ਲੈਮੀਨੇਟ'], ['Matte Laminates', 'मैट लैमिनेट', 'ਮੈਟ ਲੈਮੀਨੇਟ'], ['Textured Laminates', 'टेक्सचर्ड लैमिनेट', 'ਟੈਕਸਚਰਡ ਲੈਮੀਨੇਟ'], ['Decorative Laminates', 'डेकोरेटिव लैमिनेट', 'ਡੈਕੋਰੇਟਿਵ ਲੈਮੀਨੇਟ'], ['Solid Color Laminates', 'सॉलिड कलर लैमिनेट', 'ਸੌਲਿਡ ਕਲਰ ਲੈਮੀਨੇਟ'], ['Wooden Finish Laminates', 'वुडन फिनिश लैमिनेट', 'ਵੁੱਡਨ ਫਿਨਿਸ਼ ਲੈਮੀਨੇਟ']]],
        ['Hardware', 'हार्डवेयर', 'ਹਾਰਡਵੇਅਰ', 'hardware', 'Handles, locks, hinges, bolts and drawer channels for doors and furniture.', 'दरवाज़ों और फर्नीचर के लिए हैंडल, ताले, कब्ज़े, कुंडी और ड्रॉअर चैनल।', 'ਦਰਵਾਜ਼ਿਆਂ ਅਤੇ ਫਰਨੀਚਰ ਲਈ ਹੈਂਡਲ, ਤਾਲੇ, ਕਬਜ਼ੇ, ਕੁੰਡੀਆਂ ਅਤੇ ਦਰਾਜ਼ ਚੈਨਲ।', [
            ['Door Handles', 'दरवाज़े के हैंडल', 'ਦਰਵਾਜ਼ੇ ਦੇ ਹੈਂਡਲ'], ['Door Locks', 'दरवाज़े के ताले', 'ਦਰਵਾਜ਼ੇ ਦੇ ਤਾਲੇ'], ['Hinges', 'कब्ज़े', 'ਕਬਜ਼ੇ'], ['Tower Bolts', 'टावर बोल्ट', 'ਟਾਵਰ ਬੋਲਟ'], ['Cabinet Handles', 'कैबिनेट हैंडल', 'ਕੈਬਿਨੇਟ ਹੈਂਡਲ'], ['Drawer Channels', 'ड्रॉअर चैनल', 'ਦਰਾਜ਼ ਚੈਨਲ'], ['Furniture Fittings', 'फर्नीचर फिटिंग', 'ਫਰਨੀਚਰ ਫਿਟਿੰਗ']]],
        ['Rods and Profiles', 'रॉड और प्रोफ़ाइल', 'ਰੌਡ ਅਤੇ ਪ੍ਰੋਫਾਈਲ', 'profile', 'Curtain rods, aluminium sections and finishing profiles.', 'पर्दे की रॉड, एल्युमिनियम सेक्शन और फिनिशिंग प्रोफ़ाइल।', 'ਪਰਦਿਆਂ ਦੀਆਂ ਰੌਡਾਂ, ਐਲੂਮੀਨੀਅਮ ਸੈਕਸ਼ਨ ਅਤੇ ਫਿਨਿਸ਼ਿੰਗ ਪ੍ਰੋਫਾਈਲ।', [['Curtain Rods', 'पर्दे की रॉड', 'ਪਰਦੇ ਦੀ ਰੌਡ'], ['Aluminium Profiles', 'एल्युमिनियम प्रोफ़ाइल', 'ਐਲੂਮੀਨੀਅਮ ਪ੍ਰੋਫਾਈਲ'], ['Decorative Profiles', 'डेकोरेटिव प्रोफ़ाइल', 'ਡੈਕੋਰੇਟਿਵ ਪ੍ਰੋਫਾਈਲ']]],
        ['Nails and Fasteners', 'कील और फास्टनर', 'ਕਿੱਲ ਅਤੇ ਫਾਸਟਨਰ', 'fastener', 'Nails by the kilo or box, screws by the packet, and wall plugs.', 'कील किलो या डिब्बे में, पेंच पैकेट में, और वॉल प्लग।', 'ਕਿੱਲ ਕਿਲੋ ਜਾਂ ਡੱਬੇ ਵਿੱਚ, ਪੇਚ ਪੈਕੇਟ ਵਿੱਚ, ਅਤੇ ਵਾਲ ਪਲੱਗ।', [['Common Nails', 'साधारण कील', 'ਆਮ ਕਿੱਲ'], ['Screws', 'पेंच', 'ਪੇਚ'], ['Wall Plugs', 'वॉल प्लग', 'ਵਾਲ ਪਲੱਗ'], ['Other Fasteners', 'अन्य फास्टनर', 'ਹੋਰ ਫਾਸਟਨਰ']]],
        ['Adhesives and Accessories', 'गोंद और एक्सेसरी', 'ਗੂੰਦ ਅਤੇ ਐਕਸੈਸਰੀਜ਼', 'adhesive', 'Wood adhesives, sealants and edge bands to finish the job.', 'काम पूरा करने के लिए लकड़ी का गोंद, सीलेंट और एज बैंड।', 'ਕੰਮ ਪੂਰਾ ਕਰਨ ਲਈ ਲੱਕੜ ਦੀ ਗੂੰਦ, ਸੀਲੈਂਟ ਅਤੇ ਐੱਜ ਬੈਂਡ।', [['Wood Adhesives', 'लकड़ी का गोंद', 'ਲੱਕੜ ਦੀ ਗੂੰਦ'], ['Fevicol', 'फेविकोल', 'ਫੈਵੀਕੋਲ'], ['Sealants', 'सीलेंट', 'ਸੀਲੈਂਟ'], ['Edge Bands', 'एज बैंड', 'ਐੱਜ ਬੈਂਡ'], ['Other Accessories', 'अन्य एक्सेसरी', 'ਹੋਰ ਐਕਸੈਸਰੀਜ਼']]],
    ];

    // code => [name, hindi, punjabi, type, unit, per variation?, root categories]
    private const ATTRS = [
        'thickness' => ['Thickness', 'मोटाई', 'ਮੋਟਾਈ', 'number', 'mm', true, ['plywood', 'laminates', 'adhesives-and-accessories']], 'size' => ['Size', 'साइज़', 'ਸਾਈਜ਼', 'text', null, true, ['plywood', 'laminates', 'hardware', 'rods-and-profiles', 'adhesives-and-accessories']],
        'length' => ['Length', 'लंबाई', 'ਲੰਬਾਈ', 'text', null, true, ['rods-and-profiles', 'nails-and-fasteners', 'hardware']], 'gauge' => ['Gauge', 'गेज', 'ਗੇਜ', 'number', null, true, ['nails-and-fasteners']], 'pack' => ['Pack', 'पैक', 'ਪੈਕ', 'text', null, true, ['nails-and-fasteners', 'adhesives-and-accessories']],
        'color' => ['Colour', 'रंग', 'ਰੰਗ', 'text', null, true, ['hardware', 'rods-and-profiles', 'adhesives-and-accessories']],
        'grade' => ['Grade', 'ग्रेड', 'ਗ੍ਰੇਡ', 'text', null, false, ['plywood']], 'core' => ['Core', 'कोर', 'ਕੋਰ', 'text', null, false, ['plywood']], 'finish' => ['Finish', 'फिनिश', 'ਫਿਨਿਸ਼', 'text', null, false, ['laminates', 'hardware', 'rods-and-profiles']], 'design_no' => ['Design number', 'डिज़ाइन नंबर', 'ਡਿਜ਼ਾਈਨ ਨੰਬਰ', 'text', null, false, ['laminates']],
        'material' => ['Material', 'मटीरियल', 'ਮਟੀਰੀਅਲ', 'text', null, false, ['hardware', 'rods-and-profiles', 'nails-and-fasteners']], 'type' => ['Type', 'प्रकार', 'ਕਿਸਮ', 'text', null, false, ['hardware', 'adhesives-and-accessories']], 'standard' => ['Standard', 'मानक', 'ਮਿਆਰ', 'text', null, false, ['plywood']],
    ];

    private const SLUGS = ['Rods and Profiles' => 'rods-profiles', 'Nails and Fasteners' => 'nails-fasteners', 'Adhesives and Accessories' => 'adhesives-accessories'];

    public function run(): void
    {
        foreach (Permissions::ALL as $slug => [$group, $name]) {
            Permission::updateOrCreate(['slug' => $slug], ['group' => $group, 'name' => $name]);
        }
        foreach (Permissions::ROLES as $slug => [$name, $perms]) {
            $role = Role::firstOrCreate(['slug' => $slug], ['name' => $name, 'is_system' => true]);
            if ($role->wasRecentlyCreated || $slug === 'super-admin') { // never overwrite the owner's own changes
                $role->permissions()->sync(Permission::when($perms !== '*', fn ($q) => $q->whereIn('slug', $perms))->pluck('id'));
            }
        }
        InventoryLocation::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main store', 'is_default' => true]);

        if (Category::exists()) {
            return;
        }
        $roots = [];
        foreach (self::TREE as $n => [$name, $hi, $pa, $mat, $d, $dh, $dp, $kids]) {
            $slug = self::SLUGS[$name] ?? Str::slug($name);
            $c = Category::create(['name' => $name, 'slug' => $slug, 'material' => $mat, 'position' => $n, 'description' => $d, 'i18n' => ['hi' => ['name' => $hi, 'description' => $dh], 'pa' => ['name' => $pa, 'description' => $dp]]]);
            $roots[Str::slug($name)] = [$c->id];
            foreach ($kids as $k => [$kn, $kh, $kp]) {
                $roots[Str::slug($name)][] = Category::create(['parent_id' => $c->id, 'name' => $kn, 'slug' => Str::slug($kn), 'material' => $mat, 'position' => $k, 'i18n' => ['hi' => ['name' => $kh], 'pa' => ['name' => $kp]]])->id;
            }
        }
        $pos = 0;
        foreach (self::ATTRS as $code => [$name, $hi, $pa, $type, $unit, $variant, $in]) {
            Attribute::create(['code' => $code, 'name' => $name, 'i18n' => ['hi' => ['name' => $hi], 'pa' => ['name' => $pa]], 'type' => $type, 'unit' => $unit, 'is_variant' => $variant, 'is_filterable' => ! in_array($code, ['design_no', 'pack']), 'position' => $pos++])
                ->categories()->sync(array_merge(...array_map(fn ($r) => $roots[$r], $in)));
        }
    }
}
