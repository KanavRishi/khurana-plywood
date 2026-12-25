<?php

namespace App\Models;

class Refund extends BaseModel
{
    public function order() { return $this->belongsTo(Order::class); }
}
