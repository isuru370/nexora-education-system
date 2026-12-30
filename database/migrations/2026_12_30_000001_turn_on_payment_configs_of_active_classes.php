<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * One-time fix: an active class whose payment configuration was left off
 * (turned on again from the edit form) could not take payments ("No active
 * payment configuration found for this class"). Turn those configs on.
 * Percentages and dates are not changed; inactive classes are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('class_payment_configs')
            ->where('is_active', false)
            ->whereIn('student_class_id', DB::table('student_classes')
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->select('id'))
            ->update(['is_active' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Nothing to undo: these configs belong to active classes.
    }
};
