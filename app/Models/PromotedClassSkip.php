<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Promote Class: the rest of a student's previous class months were skipped. */
class PromotedClassSkip extends Model
{
    protected $fillable = ['student_class_enrollment_id', 'student_id', 'months', 'user_id'];

    protected $casts = ['months' => 'array'];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentClassEnrollment::class, 'student_class_enrollment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
