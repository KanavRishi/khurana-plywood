<?php

namespace App\Models;

class OrderStatusHistory extends BaseModel
{
    protected $table = 'order_status_history';
    public $timestamps = false;
    protected $casts = ['created_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
}
