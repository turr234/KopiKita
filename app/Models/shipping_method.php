<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class shipping_method extends Model
{
    protected $fillable = [
        'code',
        'name',
        'badge',
        'icon',
        'eta',
        'note',
        'cost',
        'free_on_promo',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'cost' => 'decimal:2',
        'free_on_promo' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Hanya metode pengiriman yang aktif, urut sesuai sort_order.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }
}
