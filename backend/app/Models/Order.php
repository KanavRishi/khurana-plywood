<?php

namespace App\Models;

class Order extends BaseModel
{
    protected $hidden = ['access_token', 'idempotency_key'];

    protected $casts = ['shipping_address' => 'array', 'billing_address' => 'array', 'payment_expires_at' => 'datetime', 'confirmed_at' => 'datetime', 'credit_due_on' => 'date:Y-m-d'];

    public function user() { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(OrderItem::class)->orderBy('id'); }
    public function history() { return $this->hasMany(OrderStatusHistory::class)->orderBy('id'); }
    public function payments() { return $this->hasMany(Payment::class)->orderBy('id'); }
    public function refunds() { return $this->hasMany(Refund::class)->orderBy('id'); }
    public function shipments() { return $this->hasMany(Shipment::class)->orderBy('id'); }
    public function notes() { return $this->hasMany(OrderNote::class)->latest(); }
    public function returns() { return $this->hasMany(ReturnRequest::class)->orderBy('id'); }
    public function reservations() { return $this->hasMany(StockReservation::class); }
    public function invoice() { return $this->hasOne(Invoice::class); }
}
