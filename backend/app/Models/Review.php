<?php

namespace App\Models;

class Review extends BaseModel
{
    protected $casts = ['is_verified_purchase' => 'boolean'];
    public function user() { return $this->belongsTo(User::class); }
    public function product() { return $this->belongsTo(Product::class); }
}
