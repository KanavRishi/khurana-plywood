<?php

namespace App\Models;

class PurchaseReturn extends BaseModel
{
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed(); }
}
