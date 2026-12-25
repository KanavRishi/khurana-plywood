<?php

namespace App\Models;

class PurchaseOrder extends BaseModel
{
    protected $casts = ['expected_at' => 'date:Y-m-d', 'approved_at' => 'datetime'];
    public function supplier() { return $this->belongsTo(Supplier::class); }
    public function location() { return $this->belongsTo(InventoryLocation::class, 'location_id'); }
    public function items() { return $this->hasMany(PurchaseOrderItem::class); }
    public function receipts() { return $this->hasMany(GoodsReceivedNote::class); }
}
