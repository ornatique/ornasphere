<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobworkIssueCastingAllocation extends Model
{
    protected $fillable = [
        'company_id',
        'jobwork_issue_id',
        'casting_voucher_id',
        'allocated_weight',
        'is_manual',
    ];

    protected $casts = [
        'company_id' => 'integer',
        'jobwork_issue_id' => 'integer',
        'casting_voucher_id' => 'integer',
        'allocated_weight' => 'float',
        'is_manual' => 'boolean',
    ];

    public function jobworkIssue()
    {
        return $this->belongsTo(JobworkIssue::class);
    }

    public function castingVoucher()
    {
        return $this->belongsTo(VacuumVoucher::class, 'casting_voucher_id');
    }
}
