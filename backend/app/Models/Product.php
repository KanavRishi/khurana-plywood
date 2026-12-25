<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends BaseModel
{
    use SoftDeletes;

    protected $casts = ['i18n' => 'array', 'is_featured' => 'boolean', 'show_when_out_of_stock' => 'boolean', 'allow_custom_size' => 'boolean', 'published_at' => 'datetime'];

    public function category() { return $this->belongsTo(Category::class); }
    public function brand() { return $this->belongsTo(Brand::class); }
    public function variants() { return $this->hasMany(ProductVariant::class)->orderBy('position')->orderBy('id'); }
    public function images() { return $this->hasMany(ProductImage::class)->orderBy('position')->orderBy('id'); }
    public function attributeValues() { return $this->hasMany(ProductAttributeValue::class); }
    public function reviews() { return $this->hasMany(Review::class); }

    /** Products a shopper may open: published, its date has arrived, and every category above it is visible. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where('products.status', 'published')
            ->where(fn ($w) => $w->whereNull('products.published_at')->orWhere('products.published_at', '<=', now()))
            ->whereIn('products.category_id', app(\App\Domain\Catalogue\CategoryTree::class)->visibleIds())
            ->whereHas('variants', fn ($v) => $v->where('is_active', true));
    }

    public function scopeInStock(Builder $q): Builder
    {
        return $q->whereHas('variants', fn ($v) => $v->where('is_active', true)->whereHas('stock', fn ($s) => $s->whereColumn('on_hand', '>', 'reserved')));
    }
}
