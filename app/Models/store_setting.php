<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class store_setting extends Model
{
    use HasFactory;
    protected $fillable = [
        'store_name',
        'tagline',
        'logo',
        'favicon',
        'email',
        'phone',
        'whatsapp',
        'address',
        'instagram_url',
        'tiktok_url',
        'facebook_url',
        'about',
        'minimum_stock_warning'
    ];

    public function getLogoUrlAttribute(): ?string
    {
        return MediaUrl::resolve($this->logo, null, true);
    }

    public function getFaviconUrlAttribute(): ?string
    {
        return MediaUrl::resolve($this->favicon, null, true);
    }
}
