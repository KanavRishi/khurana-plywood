<?php

namespace App\Models;

class Attribute extends BaseModel
{
    protected $casts = ['i18n' => 'array', 'is_variant' => 'boolean', 'is_filterable' => 'boolean'];
    public function categories() { return $this->belongsToMany(Category::class); }
}
