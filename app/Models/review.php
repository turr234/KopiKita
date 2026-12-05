<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class review extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'product_id',
        'order_item_id',
        'rating',
        'review',
        'image',
        'is_visible'
    ];

    public function getImageUrlAttribute(): ?string
    {
        return MediaUrl::resolve($this->image);
    }
}
