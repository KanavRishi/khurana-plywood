<?php

namespace App\Models;

class StockReservation extends BaseModel
{
    public function item() { return $this->belongsTo(OrderItem::class, 'order_item_id'); }
}
