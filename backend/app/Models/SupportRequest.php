<?php

namespace App\Models;

class SupportRequest extends BaseModel
{
    public function user() { return $this->belongsTo(User::class); }
}
