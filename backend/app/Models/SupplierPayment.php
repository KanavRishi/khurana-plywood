<?php

namespace App\Models;

class SupplierPayment extends BaseModel
{
    protected $casts = ['paid_on' => 'date:Y-m-d'];
    public function supplier() { return $this->belongsTo(Supplier::class); }
}
