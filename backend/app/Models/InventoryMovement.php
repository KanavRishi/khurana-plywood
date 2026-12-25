<?php

namespace App\Models;

class InventoryMovement extends BaseModel
{
    public $timestamps = false;
    protected $casts = ['created_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
    public function location() { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'variant_id')->withTrashed(); }
    public function reference() { return $this->morphTo(); }
}
