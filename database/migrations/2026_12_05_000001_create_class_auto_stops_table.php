<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Classes stopped by the nightly job after N class days in a row were
 * cancelled (ClassAutoStopService). Keeps what was changed, so the class
 * can be made active again as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_auto_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('student_class_id')->constrained('student_classes');
            $table->unsignedSmallInteger('cancelled_days');     // class days in a row
            $table->date('first_cancelled_date')->nullable();
            $table->date('last_cancelled_date')->nullable();
            $table->date('last_held_date')->nullable();        // the last class day held before
            $table->json('changes');                            // was_ongoing, pattern_ids, schedule_ids
            $table->string('status', 20)->default('stopped');   // stopped | reactivated
            $table->timestamp('stopped_at');
            $table->foreignId('reactivated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reactivated_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'branch_id']);
            $table->index(['student_class_id', 'reactivated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_auto_stops');
    }
};
