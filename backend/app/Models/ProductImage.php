<?php

namespace App\Models;

class ProductImage extends BaseModel
{
    public function getUrlAttribute(): string { return \Illuminate\Support\Facades\Storage::disk(config('shop.media_disk'))->url($this->path); }
}
