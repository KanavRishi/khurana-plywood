<?php

namespace App\Models;

class WishlistItem extends BaseModel
{
    public function product() { return $this->belongsTo(Product::class); }
}
