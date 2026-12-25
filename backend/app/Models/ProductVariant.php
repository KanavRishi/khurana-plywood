<?php

namespace App\Models;

use App\Support\Num;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends BaseModel
{
    use SoftDeletes;

    protected $casts = ['is_active' => 'boolean'];

    /** Cost must never leave through an accidental serialisation. Admin presenters add it back when allowed. */
    protected $hidden = ['cost_price', 'wholesale_price'];

    public function product() { return $this->belongsTo(Product::class)->withTrashed(); }
    public function stock() { return $this->hasMany(Inventory::class, 'variant_id'); }
    public function attributeValues() { return $this->hasMany(VariantAttributeValue::class, 'variant_id'); }
    public function units() { return $this->hasMany(VariantUnit::class, 'variant_id'); }

    /** Sellable quantity in thousandths of the base unit. */
    public function availableMilli(): int
    {
        return $this->stock->sum(fn ($s) => Num::milli($s->on_hand) - Num::milli($s->reserved));
    }
}
