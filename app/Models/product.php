<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class product extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'sku',
        'description',
        'origin',
        'tasting_notes',
        'price',
        'discount_price',
        'stock',
        'weight',
        'main_image',
        'is_featured',
        'is_active',
        'sold_count'
    ];

    protected $appends = ['main_image_url'];

    public function images()
    {
        return $this->hasMany(product_image::class, 'product_id')
            ->orderByDesc('is_primary')
            ->orderBy('sort_order');
    }

    public function getMainImageUrlAttribute(): ?string
    {
        if (!empty($this->main_image)) {
            return MediaUrl::resolve($this->main_image);
        }

        $gallery = $this->relationLoaded('images')
            ? $this->images
            : $this->images()->get();

        $primary = $gallery->firstWhere('is_primary', true) ?? $gallery->first();
        if ($primary && !empty($primary->image)) {
            return MediaUrl::resolve($primary->image);
        }

        return null;
    }
}
