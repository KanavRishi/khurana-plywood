<?php

namespace App\Models;

class PaymentEvent extends BaseModel
{
    protected $casts = ['payload' => 'array', 'processed_at' => 'datetime'];
}
