<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Partner extends Model
{
    protected $table = 'partner';
    protected $primaryKey = 'partner_id';

    protected $fillable = [
        'name',
        'contact_name',
        'contact_phone',
        'callback_phone',
        'account_id',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id', 'account_id');
    }

    public function banners(): HasMany
    {
        return $this->hasMany(PartnerBanner::class, 'partner_id', 'partner_id');
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(BannerSubmission::class, 'partner_id', 'partner_id');
    }
}
