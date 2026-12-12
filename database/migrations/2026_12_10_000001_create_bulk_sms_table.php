<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk SMS (feature bulk_sms): one row per message sent to guardians.
 * The phone numbers are not kept here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_sms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('message');
            $table->json('audience');                 // who: all / grades / teachers + status
            $table->string('audience_label', 255);
            $table->unsignedInteger('students')->default(0);
            $table->unsignedInteger('recipients')->default(0); // unique numbers
            $table->boolean('is_unicode')->default(false);
            $table->unsignedSmallInteger('parts')->default(1); // SMS per message
            $table->unsignedInteger('sms_count')->default(0);  // recipients x parts
            $table->decimal('price', 8, 2)->default(0);
            $table->decimal('cost', 10, 2)->default(0);
            $table->string('status', 20)->default('sending');  // sending, sent, partial, failed
            $table->unsignedInteger('sent')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->string('last_error', 500)->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_sms');
    }
};
