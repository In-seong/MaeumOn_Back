<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Customer extends Model
{
    use SoftDeletes, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logAll()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
    protected $table = 'customer';
    protected $primaryKey = 'customer_id';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'customer_id',
        'account_id',
        'agent_id',
        'name',
        'resident_number',
        'gender',
        'birth_date',
        'phone',
        'email',
        'address',
        'detailed_address',
        'job',
        'telecom',
        'hospital',
        'acquisition_channel',
        'acquisition_note',
        'monthly_premium',
        'category',
        'last_contact_date',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'birth_date' => 'date',
        'last_contact_date' => 'date',
    ];

    /**
     * 주민등록번호 조회 시 복호화 (평문이면 그대로 반환)
     */
    public function getResidentNumberAttribute(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;

        try {
            return \Illuminate\Support\Facades\Crypt::decryptString($value);
        } catch (\Exception $e) {
            // 아직 암호화 안 된 평문 데이터
            return $value;
        }
    }

    /**
     * 주민등록번호 저장 시 암호화
     * ※ DB 컬럼을 TEXT로 변경한 후에만 암호화 저장됨
     */
    public function setResidentNumberAttribute(?string $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['resident_number'] = $value;
            return;
        }

        // 이미 암호화된 값이면 그대로
        try {
            \Illuminate\Support\Facades\Crypt::decryptString($value);
            $this->attributes['resident_number'] = $value;
            return;
        } catch (\Exception $e) {
            // 평문 → 암호화 시도
        }

        $this->attributes['resident_number'] = \Illuminate\Support\Facades\Crypt::encryptString($value);
    }

    public function getMaskedResidentNumber(): ?string
    {
        $rn = $this->resident_number;
        if ($rn === null || $rn === '') return null;

        $cleaned = preg_replace('/\D/', '', $rn);
        if (strlen($cleaned) >= 7) {
            return substr($cleaned, 0, 6) . '-' . substr($cleaned, 6, 1) . '******';
        }
        if (strlen($cleaned) === 6) {
            return $cleaned;
        }
        return $cleaned;
    }

    public function account()
    {
        return $this->belongsTo(Account::class, 'account_id', 'account_id');
    }

    public function agent()
    {
        return $this->belongsTo(Agent::class, 'agent_id', 'agent_id');
    }

    public function insuranceClaims()
    {
        return $this->hasMany(InsuranceClaim::class, 'customer_id', 'customer_id');
    }

    public function batchClaims()
    {
        return $this->hasMany(BatchClaim::class, 'customer_id', 'customer_id');
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class, 'customer_id', 'customer_id');
    }

    public function memos()
    {
        return $this->hasMany(Memo::class, 'customer_id', 'customer_id');
    }

    public function latestMemo()
    {
        return $this->hasOne(Memo::class, 'customer_id', 'customer_id')
            ->orderByDesc('memo_date')
            ->orderByDesc('memo_id');
    }

    public function consultations()
    {
        return $this->hasMany(Consultation::class, 'customer_id', 'customer_id');
    }

    public function disclosureObligations()
    {
        return $this->hasMany(DisclosureObligation::class, 'customer_id', 'customer_id');
    }

    public function medicalRecords()
    {
        return $this->hasMany(MedicalRecord::class, 'customer_id', 'customer_id');
    }

    public function insurances()
    {
        return $this->hasMany(Insurance::class, 'customer_id', 'customer_id');
    }

    public function credit4uAccount()
    {
        return $this->hasOne(Credit4uAccount::class, 'customer_id', 'customer_id');
    }

    public function insuranceStatistics()
    {
        return $this->hasMany(InsuranceStatistics::class, 'customer_id', 'customer_id');
    }

    public function insurancePaymentHistories()
    {
        return $this->hasMany(InsurancePaymentHistory::class, 'customer_id', 'customer_id');
    }

    public function healthExternalAccount()
    {
        return $this->hasOne(HealthExternalAccount::class, 'customer_id', 'customer_id');
    }

    public function healthCheckups()
    {
        return $this->hasMany(HealthCheckup::class, 'customer_id', 'customer_id');
    }

    public function healthPredictions()
    {
        return $this->hasMany(HealthPrediction::class, 'customer_id', 'customer_id');
    }

    public function meetings()
    {
        return $this->hasMany(CustomerMeeting::class, 'customer_id', 'customer_id');
    }
}
