<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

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
        'grind_options',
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

    protected static function booted(): void
    {
        static::creating(function (product $p) {
            $p->slug = filled($p->slug) ? Str::slug($p->slug) : static::uniqueSlug($p->name);
            $p->sku  = filled($p->sku)  ? $p->sku        : static::uniqueSku();
        });

        static::updating(function (product $p) {
            if (blank($p->slug)) {
                $p->slug = static::uniqueSlug($p->name);
            }
        });
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'produk';
        $slug = $base;
        $n = 2;
        while (static::where('slug', $slug)->exists()) {
            $slug = $base . '-' . $n++;
        }
        return $slug;
    }

    private static function uniqueSku(): string
    {
        $next = (int) static::max('id') + 1;
        do {
            $sku = 'KPK-' . strtoupper(Str::random(3)) . '-' . str_pad((string) $next++, 3, '0', STR_PAD_LEFT);
        } while (static::where('sku', $sku)->exists());
        return $sku;
    }

    public function getGrindIdsAttribute(): array
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string) $this->grind_options))));
        return $ids ?: \App\Models\JenisProducts::orderBy('id')->pluck('id')->all();
    }
}
