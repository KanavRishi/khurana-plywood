<?php

namespace App\Models;

class Payment extends BaseModel
{
    protected $casts = ['captured_at' => 'datetime'];
    public function order() { return $this->belongsTo(Order::class); }
}
