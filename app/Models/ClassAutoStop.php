<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A class stopped after N class days in a row were cancelled. */
class ClassAutoStop extends Model
{
    public const STOPPED = 'stopped';
    public const REACTIVATED = 'reactivated';

    protected $fillable = [
        'branch_id',
        'student_class_id',
        'cancelled_days',
        'first_cancelled_date',
        'last_cancelled_date',
        'last_held_date',
        'changes',
        'status',
        'stopped_at',
        'reactivated_by',
        'reactivated_at',
    ];

    protected $casts = [
        'changes' => 'array',
        'first_cancelled_date' => 'date',
        'last_cancelled_date' => 'date',
        'last_held_date' => 'date',
        'stopped_at' => 'datetime',
        'reactivated_at' => 'datetime',
    ];

    public function studentClass(): BelongsTo
    {
        return $this->belongsTo(StudentClass::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function reactivatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reactivated_by');
    }
}
