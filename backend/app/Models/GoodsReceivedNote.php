<?php

namespace App\Models;

class GoodsReceivedNote extends BaseModel
{
    protected $casts = ['due_date' => 'date:Y-m-d', 'supplier_invoice_date' => 'date:Y-m-d'];
    public function items() { return $this->hasMany(GoodsReceivedItem::class); }
    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
}
