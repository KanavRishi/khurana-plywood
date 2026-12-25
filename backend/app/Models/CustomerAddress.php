<?php

namespace App\Models;

class CustomerAddress extends BaseModel
{
    protected $casts = ['is_default' => 'boolean'];
}
