<?php

namespace App\Models;

class AuditLog extends BaseModel
{
    public $timestamps = false;
    protected $casts = ['before' => 'array', 'after' => 'array', 'created_at' => 'datetime'];
    public function user() { return $this->belongsTo(User::class); }
}
