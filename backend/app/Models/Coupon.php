<?php

namespace App\Models;

class Coupon extends BaseModel
{
    protected $casts = ['is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
