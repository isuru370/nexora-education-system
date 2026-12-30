<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash closing (feature "cash_closing"): one cashier's drawer from opening
 * (with a float) to closing (counted by notes), then received by an admin.
 * The money lines themselves are not copied: they are read from the payment
 * / expense tables by who recorded them and when (CashClosingService).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained('branches');
            $table->foreignId('user_id')->constrained('users');

            $table->dateTime('opened_at');
            $table->decimal('opening_float', 12, 2)->default(0);
            $table->string('open_note', 255)->nullable();

            $table->dateTime('closed_at')->nullable();
            $table->decimal('cash_in', 12, 2)->nullable();
            $table->decimal('cash_out', 12, 2)->nullable();
            $table->decimal('expected_cash', 12, 2)->nullable();
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
            $table->json('denominations')->nullable();
            $table->json('lines')->nullable();
            $table->string('close_note', 500)->nullable();

            // open -> closed -> received (an admin took the money)
            $table->string('status', 20)->default('open');
            $table->foreignId('received_by')->nullable()->constrained('users');
            $table->dateTime('received_at')->nullable();
            $table->string('receive_note', 255)->nullable();
            $table->unsignedSmallInteger('reopen_count')->default(0);

            $table->timestamps();

            $table->index(['branch_id', 'status', 'opened_at'], 'cash_sessions_branch_status_idx');
            $table->index(['user_id', 'status'], 'cash_sessions_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_sessions');
    }
};
