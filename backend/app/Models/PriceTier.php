<?php

namespace App\Models;

class PriceTier extends BaseModel
{
    public function category() { return $this->belongsTo(Category::class); }
    public function product() { return $this->belongsTo(Product::class); }
}
