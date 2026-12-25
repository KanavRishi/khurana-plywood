<?php

namespace App\Models;

class VariantAttributeValue extends BaseModel
{
    public $timestamps = false;
    public function attribute() { return $this->belongsTo(Attribute::class); }
}
