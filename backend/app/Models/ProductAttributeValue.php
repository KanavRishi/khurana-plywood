<?php

namespace App\Models;

class ProductAttributeValue extends BaseModel
{
    public $timestamps = false;
    public function attribute() { return $this->belongsTo(Attribute::class); }
}
