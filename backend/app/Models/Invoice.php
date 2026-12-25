<?php

namespace App\Models;

class Invoice extends BaseModel
{
    protected $casts = ['seller' => 'array', 'issued_at' => 'datetime'];
    public function order() { return $this->belongsTo(Order::class); }
}
