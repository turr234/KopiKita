<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\JenisProducts;

class product_image extends Model
{
    use HasFactory;
    protected $fillable = [
        'product_id',
        'image',
        'is_primary',
        'sort_order'
    ];

    protected $appends = ['image_url'];

    public function product()
    {
        return $this->belongsTo(product::class, 'product_id');
    }

    public function getImageUrlAttribute(): ?string
    {
        return MediaUrl::resolve($this->image);
    }
}
