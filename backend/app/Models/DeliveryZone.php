<?php

namespace App\Models;

class DeliveryZone extends BaseModel
{
    protected $casts = ['cod_allowed' => 'boolean', 'is_active' => 'boolean'];
}
