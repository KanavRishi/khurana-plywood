<?php

namespace App\Models;

class PriceList extends BaseModel
{
    protected $casts = ['is_active' => 'boolean'];
    public function items() { return $this->hasMany(PriceListItem::class); }
}
