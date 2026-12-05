<?php

namespace App\Models;

use App\Support\MediaUrl;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class bank_account extends Model
{
    use HasFactory;

    protected $fillable = [
        'bank_name',
        'account_number',
        'account_holder',
        'logo',
        'intructions',
        'is_active'
    ];

    public function getLogoUrlAttribute(): ?string
    {
        return MediaUrl::resolve($this->logo);
    }
}
