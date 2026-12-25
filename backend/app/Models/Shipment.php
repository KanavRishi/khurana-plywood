<?php

namespace App\Models;

class Shipment extends BaseModel
{
    protected $casts = ['dispatched_at' => 'datetime', 'delivered_at' => 'datetime'];
    public function items() { return $this->hasMany(ShipmentItem::class); }
}
