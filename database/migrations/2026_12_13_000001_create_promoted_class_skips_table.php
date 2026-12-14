<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Promote Class: the cashier skipped the rest of a student's previous
 * class months (not paid, not owed). Then the payment screen shows the new
 * class instead of the previous one. Deleting the row (Undo) brings it back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promoted_class_skips', function (Blueprint $table) {
            $table->id();
            // the student's place in the previous (promoted) class
            $table->foreignId('student_class_enrollment_id')->unique()->constrained('student_class_enrollments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->json('months');                              // the due months when skipped
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promoted_class_skips');
    }
};
