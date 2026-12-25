<?php

namespace App\Models;

class PurchaseOrderItem extends BaseModel
{
    public $timestamps = false;
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed(); }
}
