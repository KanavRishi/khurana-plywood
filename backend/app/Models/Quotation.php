<?php

namespace App\Models;

class Quotation extends BaseModel
{
    protected $casts = ['valid_until' => 'date:Y-m-d'];
    public function items() { return $this->hasMany(QuotationItem::class)->orderBy('id'); }
    public function user() { return $this->belongsTo(User::class); }
    public function order() { return $this->belongsTo(Order::class); }
}
