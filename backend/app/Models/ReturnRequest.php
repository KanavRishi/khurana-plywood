<?php

namespace App\Models;

class ReturnRequest extends BaseModel
{
    public function order() { return $this->belongsTo(Order::class); }
    public function item() { return $this->belongsTo(OrderItem::class, 'order_item_id'); }
}
