<?php

namespace App\Models;

class ShipmentItem extends BaseModel
{
    public $timestamps = false;
    public function orderItem() { return $this->belongsTo(OrderItem::class); }
}
