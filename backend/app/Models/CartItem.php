<?php

namespace App\Models;

class CartItem extends BaseModel
{
    protected $casts = ['saved_for_later' => 'boolean'];
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id'); }
}
