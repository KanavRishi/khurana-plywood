<?php

namespace App\Models;

class OrderItem extends BaseModel
{
    public $timestamps = false;
    protected $casts = ['specs' => 'array'];
    public function order() { return $this->belongsTo(Order::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed(); }
}
