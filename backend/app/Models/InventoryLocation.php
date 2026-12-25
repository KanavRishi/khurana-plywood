<?php

namespace App\Models;

class InventoryLocation extends BaseModel
{
    protected $casts = ['is_default' => 'boolean', 'is_active' => 'boolean'];
}
