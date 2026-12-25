<?php

namespace App\Models;

class Supplier extends BaseModel
{
    protected $casts = ['is_active' => 'boolean'];
    public function purchaseOrders() { return $this->hasMany(PurchaseOrder::class); }
}
