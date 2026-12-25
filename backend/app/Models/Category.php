<?php

namespace App\Models;

class Category extends BaseModel
{
    protected $casts = ['i18n' => 'array', 'is_visible' => 'boolean'];
    public function parent() { return $this->belongsTo(self::class, 'parent_id'); }
    public function children() { return $this->hasMany(self::class, 'parent_id')->orderBy('position'); }
    public function products() { return $this->hasMany(Product::class); }
    public function attributeDefs() { return $this->belongsToMany(Attribute::class); }
}
