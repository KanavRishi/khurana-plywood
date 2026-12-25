<?php

namespace App\Models;

class OrderNote extends BaseModel
{
    public function user() { return $this->belongsTo(User::class); }
}
