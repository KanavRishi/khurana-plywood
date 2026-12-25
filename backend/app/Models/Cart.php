<?php

namespace App\Models;

class Cart extends BaseModel
{
    public function items() { return $this->hasMany(CartItem::class)->orderBy('id'); }
    public function user() { return $this->belongsTo(User::class); }
}
