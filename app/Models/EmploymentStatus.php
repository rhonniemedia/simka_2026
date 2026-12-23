<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmploymentStatus extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'staff_employment_statuses';

    public $incrementing = false;
    protected $keyType = 'string';

    protected $guarded = ['id'];

    protected $casts = [
        'is_asn'             => 'boolean',
        'has_grade_history'  => 'boolean',
        'has_salary_history' => 'boolean',
        'has_prior_service'  => 'boolean',
        'is_system'          => 'boolean',
    ];
}
