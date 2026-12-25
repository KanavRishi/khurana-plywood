<?php

namespace App\Models;

class Banner extends BaseModel
{
    protected $casts = ['i18n' => 'array', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
}
