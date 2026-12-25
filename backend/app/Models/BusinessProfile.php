<?php

namespace App\Models;

class BusinessProfile extends BaseModel
{
    protected $casts = ['reviewed_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
    public function priceList() { return $this->belongsTo(PriceList::class); }
}
