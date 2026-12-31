<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Salary day (App\Support\SalaryDay): the salary month each class fee split
 * and each advance / deduction belongs to (first day of the month).
 *
 * Existing rows get the month of the date the money came in - the same
 * month the salary pages used until now, so nothing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_split_snapshots', function (Blueprint $table) {
            $table->date('salary_month')->nullable()->after('payment_date');
            $table->index(['branch_id', 'teacher_id', 'salary_month'], 'pss_branch_teacher_salary_month_idx');
        });

        Schema::table('teacher_payments', function (Blueprint $table) {
            $table->date('salary_month')->nullable()->after('payment_date');
            $table->index(['branch_id', 'teacher_id', 'salary_month'], 'tp_branch_teacher_salary_month_idx');
        });

        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        $month = fn (string $column) => $sqlite
            ? "date({$column}, 'start of month')"
            : "DATE_FORMAT({$column}, '%Y-%m-01')";

        DB::statement('UPDATE payment_split_snapshots SET salary_month = ' . $month('payment_date') . ' WHERE salary_month IS NULL');
        DB::statement('UPDATE teacher_payments SET salary_month = ' . $month('payment_date') . ' WHERE salary_month IS NULL');
    }

    public function down(): void
    {
        Schema::table('teacher_payments', function (Blueprint $table) {
            $table->dropIndex('tp_branch_teacher_salary_month_idx');
            $table->dropColumn('salary_month');
        });

        Schema::table('payment_split_snapshots', function (Blueprint $table) {
            $table->dropIndex('pss_branch_teacher_salary_month_idx');
            $table->dropColumn('salary_month');
        });
    }
};
