<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customerprofession extends Model
{
    protected $fillable = [
        'customer_id',
        'profession_id',
        'customertype_id',
        'employmentstatus_id',
        'employmentlocation_id',
        'registertype_id',
        'registrationnumber',
        'uuid',
        'employmentsector',
        'province',
        'city',
        'employername',
        'employeraddress',
        'position',
        'status',
        'year',
        'created_by',
        'tire_id',
    ];

    /** Professions that exist in Sage as a customer, optionally limited to certain codes. */
    public function scopeInSage($query, ?array $codes = null)
    {
        return $query->where('sage_sync_status', 'SYNCED')->whereNotNull('sage_customer_code')
            ->when($codes, fn ($q) => $q->whereIn('sage_customer_code', $codes));
    }

    /** Approved (registration or profession) and still without a registration number. */
    public function scopeAwaitingNumber($query)
    {
        return $query->where(fn ($q) => $q->whereNull('registrationnumber')->orWhere('registrationnumber', ''))
            ->where('status', '!=', 'REJECTED')
            ->where(fn ($q) => $q->where('status', 'APPROVED')->orWhereHas('registration', fn ($r) => $r->where('status', 'APPROVED')))
            ->whereHas('customer');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function profession()
    {
        return $this->belongsTo(Profession::class);
    }

    public function customertype()
    {
        return $this->belongsTo(Customertype::class);
    }

    public function employmentstatus()
    {
        return $this->belongsTo(Employmentstatus::class);
    }

    public function employmentlocation()
    {
        return $this->belongsTo(Employmentlocation::class);
    }

    public function registertype()
    {
        return $this->belongsTo(Registertype::class);
    }

    public function registration()
    {
        return $this->hasOne(Customerregistration::class);
    }

    public function applications()
    {
        return $this->hasMany(Customerapplication::class);
    }

    public function documents()
    {
        return $this->hasMany(Customerprofessiondocument::class);
    }

    public function qualifications()
    {
        return $this->hasMany(Customerprofessionqualification::class);
    }

    public function qualificationassessments()
    {
        return $this->hasMany(Customerprofessionqualificationassessment::class);
    }

    public function comments()
    {
        return $this->hasMany(Customerprofessioncomment::class);
    }

    public function institutions()
    {
        return $this->hasMany(Customerprofessioninstitution::class);
    }

    public function studentqualifications()
    {
        return $this->hasOne(Studentqualification::class);
    }

    public function placements()
    {
        return $this->hasMany(Studentplacement::class);
    }

    /**
     * Get the last approved application and check if it's compliant
     *
     * @return array Returns an array with the application and compliance status
     */
    public function getLastApprovedApplicationCompliance(): array
    {
        $lastApprovedApplication = $this->applications()
            ->where('status', 'APPROVED')
            ->orderBy('updated_at', 'desc')
            ->first();

        if (! $lastApprovedApplication) {
            return [
                'application' => null,
                'is_compliant' => false,
                'status' => 'No approved application found',
            ];
        }

        $isCompliant = $lastApprovedApplication->isValid();

        return [
            'application' => $lastApprovedApplication,
            'is_compliant' => $isCompliant,
            'status' => $isCompliant ? 'Compliant' : 'Non-compliant',
            'certificate_expiry_date' => $lastApprovedApplication->certificate_expiry_date,
            'certificate_status' => $lastApprovedApplication->certificate_status,
        ];
    }

    /**
     * Get the compliance status of the last approved application
     *
     * @return string 'Compliant', 'Non-compliant', or 'No approved application found'
     */
    public function getComplianceStatusAttribute(): string
    {
        $result = $this->getLastApprovedApplicationCompliance();

        return $result['status'];
    }

    /**
     * Check if the last approved application is compliant
     *
     * @return bool True if compliant, false otherwise
     */
    public function isCompliant(): bool
    {
        $result = $this->getLastApprovedApplicationCompliance();

        return $result['is_compliant'];
    }

    public function totalcdpoints($year = null)
    {
        if ($year) {
            return $this->hasMany(Mycdp::class)->where('year', $year)->where('status', 'PROCESSED')->sum('points');
        } else {
            $defaultyear = date('Y') - 1;

            return $this->hasMany(Mycdp::class)->where('year', '>=', $defaultyear)->where('status', 'PROCESSED')->sum('points');
        }
    }

    public function tire()
    {
        return $this->belongsTo(Tire::class);
    }
}
