<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BannerSubmission extends Model
{
    protected $table = 'banner_submission';
    protected $primaryKey = 'submission_id';
    public $timestamps = false;

    protected $fillable = [
        'partner_banner_id',
        'partner_id',
        'agent_id',
        'agent_name',
        'agent_phone',
        'category',
        'form_data',
    ];

    protected $casts = [
        'form_data' => 'array',
        'created_at' => 'datetime',
    ];

    public function partnerBanner(): BelongsTo
    {
        return $this->belongsTo(PartnerBanner::class, 'partner_banner_id', 'partner_banner_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class, 'partner_id', 'partner_id');
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'agent_id', 'agent_id');
    }
}
