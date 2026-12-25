<?php

namespace App\Models;

class Brand extends BaseModel
{
    protected $casts = ['is_featured' => 'boolean', 'is_visible' => 'boolean'];
    public function products() { return $this->hasMany(Product::class); }
}
