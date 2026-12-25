<?php

namespace App\Models;

class Inventory extends BaseModel
{
    protected $table = 'inventory';
    public function location() { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
