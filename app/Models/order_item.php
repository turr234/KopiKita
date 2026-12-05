<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class order_item extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'product_id',
        'product_name',
        'product_sku',
        'product_image',
        'price',
        'quantity',
        'subtotal'
    ];

    protected $appends = ['product_image_url'];

    public function order()
    {
        return $this->belongsTo(order::class, 'order_id');
    }

    public function product()
    {
        return $this->belongsTo(product::class, 'product_id');
    }

    public function getProductImageUrlAttribute(): ?string
    {
        if (!empty($this->product_image)) {
            return MediaUrl::resolve($this->product_image);
        }

        return $this->product?->main_image_url;
    }
}
