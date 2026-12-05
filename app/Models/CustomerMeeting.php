<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerMeeting extends Model
{
    protected $table = 'customer_meeting';
    protected $primaryKey = 'meeting_id';

    protected $fillable = [
        'customer_id',
        'agent_id',
        'meeting_round',
        'meeting_datetime',
        'meeting_place',
        'companion',
        'insurance_check_agreed',
        'existing_premium',
        'customer_needs',
        'analysis_requested',
        'expected_amount',
        'analysis_completed',
        'proposal_attachment',
        'proposed_company',
        'proposed_premium',
        'customer_reaction',
        'rejection_reason',
        'final_proposed_premium',
        'intent_to_join',
        'underwriting_started',
        'contract_amount',
        'non_contract_reason',
        'final_contract_amount',
        'policy_delivered',
        'family_additional',
        'referral_secured',
        'followup_schedule',
        'final_result',
        'next_meeting_date',
        'notes',
    ];

    protected $casts = [
        'meeting_round' => 'integer',
        'meeting_datetime' => 'datetime',
        'insurance_check_agreed' => 'boolean',
        'analysis_requested' => 'boolean',
        'analysis_completed' => 'boolean',
        'intent_to_join' => 'boolean',
        'underwriting_started' => 'boolean',
        'policy_delivered' => 'boolean',
        'next_meeting_date' => 'datetime',
        'followup_schedule' => 'date',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'customer_id');
    }

    public function agent()
    {
        return $this->belongsTo(Agent::class, 'agent_id', 'agent_id');
    }
}
