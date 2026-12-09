<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Support\CardMode;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Throwable;

/**
 * Move an institute from the first Nexora system (one branch, no branch_id,
 * class fee on class_category_fees.fee) into this one.
 *
 *   php artisan nexora:import-nexora-v1 --dry-run
 *   php artisan nexora:import-nexora-v1
 *
 * Reads the old database through the "legacy" connection (LEGACY_DB_* in
 * .env), read only. Everything goes to the one branch (MAIN). The old IDs are
 * kept (students, classes, enrollments, payments, receipts...), so QR codes,
 * receipt numbers and portal logins stay the same.
 *
 * Class days: none from --drop-from (default 2027-01-01) on, nor the weekly
 * timetables that start then. Days before --today: "ongoing" -> completed,
 * "scheduled" -> cancelled (no attendance was marked).
 *
 * Only into a new system: stops when students / classes / payments are
 * already there. --dry-run does the whole import and rolls it back.
 */
class ImportNexoraV1Command extends Command
{
    protected $signature = 'nexora:import-nexora-v1
        {--connection=legacy : the old database connection}
        {--branch= : branch id / code / name (default: the only branch, or MAIN)}
        {--today= : class days before this date are closed (default: today)}
        {--drop-from=2027-01-01 : class days and timetables from this date are not brought}
        {--dry-run : do it all, show the counts, then undo}';

    protected $description = 'Import an institute from the first Nexora system (old IDs kept)';

    /** Old tables not brought (access pages, login tokens, logs of the old server...). */
    private const NOT_BROUGHT = [
        'pages', 'permissions', 'personal_access_tokens', 'backup_logs', 'migrations',
        'jobs', 'failed_jobs', 'password_reset_otps', 'mobile_devices', 'mobile_sync_logs',
        'fcm_tokens', 'user_types', 'users', 'system_users', 'grades', 'class_categories',
        'banks', 'bank_branches', 'student_id_cards',
    ];

    /** Columns that hold a user id. */
    private const USER_COLUMNS = ['user_id', 'created_by', 'updated_by', 'cancelled_by', 'marked_by', 'issued_by', 'deleted_by'];

    /** Tables in the order they go in (parents first). */
    private const ORDER = [
        'subjects', 'teachers', 'class_halls', 'student_classes', 'class_category_fees',
        'organizers', 'class_payment_configs', 'class_schedule_patterns', 'class_schedules',
        'students', 'student_portal_logins', 'temporary_id_cards', 'quick_photos',
        'admissions', 'admission_payments', 'payment_reasons',
        'student_class_enrollments', 'payments', 'payment_split_snapshots', 'student_attendances',
        'exams', 'student_results', 'student_tutes', 'notifications',
        'extra_incomes', 'institute_payments', 'teacher_salaries', 'teacher_payments', 'organizer_payments',
        'activity_logs',
    ];

    private Connection $old;

    private int $branchId;

    private array $userMap = [];

    private array $gradeMap = [];

    private array $categoryMap = [];

    private array $bankBranchIds = [];

    /** class_category_fee_id => default option id */
    private array $defaultOption = [];

    /** class_category_fee_id => fee */
    private array $feeOf = [];

    private array $droppedPatterns = [];

    private string $today;

    private string $dropFrom;

    private array $report = [];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        try {
            $this->old = DB::connection((string) $this->option('connection'));
            $this->checkOldDatabase();
            $this->checkNewDatabaseIsEmpty();
            $this->branchId = $this->branch()->id;
            $this->today = Carbon::parse($this->option('today') ?: now()->toDateString())->toDateString();
            $this->dropFrom = Carbon::parse((string) $this->option('drop-from'))->toDateString();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($dry ? '[DRY RUN] ' : '') . 'Importing into branch #' . $this->branchId
            . "; class days from {$this->dropFrom} left out; days before {$this->today} closed.");

        DB::beginTransaction();

        try {
            $this->users();
            $this->grades();
            $this->categories();
            $this->bankBranches();

            foreach (self::ORDER as $table) {
                $this->copy($table);
            }

            $this->cardDownloads();
            $this->receiptCounter();
            $this->teacherBranches();

            $problems = $this->check();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('Stopped, nothing was changed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Table', 'Old', 'Brought', 'Note'], $this->report);

        if ($problems) {
            DB::rollBack();
            foreach ($problems as $problem) {
                $this->error($problem);
            }
            $this->error('Checks failed: nothing was changed.');

            return self::FAILURE;
        }

        if ($dry) {
            DB::rollBack();
            $this->warn('[DRY RUN] All checks passed. Nothing was changed.');

            return self::SUCCESS;
        }

        DB::commit();
        CardMode::set(CardMode::TEMPORARY);
        $this->info('Done. Card mode: temporary card first, permanent card later.');

        return self::SUCCESS;
    }

    private function checkOldDatabase(): void
    {
        $schema = $this->old->getSchemaBuilder();

        foreach (['students', 'student_classes', 'class_category_fees', 'payments', 'users'] as $table) {
            if (!$schema->hasTable($table)) {
                throw new RuntimeException("The old database has no {$table} table: check LEGACY_DB_*.");
            }
        }

        if (!$schema->hasColumn('class_category_fees', 'fee') || $schema->hasColumn('students', 'branch_id')) {
            throw new RuntimeException('This is not a first-version Nexora database (class_category_fees.fee, no branches).');
        }
    }

    private function checkNewDatabaseIsEmpty(): void
    {
        foreach (['students', 'student_classes', 'payments', 'teachers'] as $table) {
            if (DB::table($table)->exists()) {
                throw new RuntimeException("This system already has {$table}: import only into a new system.");
            }
        }
    }

    private function branch(): Branch
    {
        $option = $this->option('branch');

        if ($option) {
            return Branch::query()->where('id', ctype_digit((string) $option) ? (int) $option : 0)
                ->orWhereRaw('LOWER(code) = ?', [strtolower((string) $option)])
                ->orWhereRaw('LOWER(name) = ?', [strtolower((string) $option)])
                ->first() ?? throw new RuntimeException("Branch not found: {$option}");
        }

        $active = Branch::query()->where('is_active', true)->get();

        return $active->count() === 1
            ? $active->first()
            : (Branch::query()->where('code', 'MAIN')->first() ?? throw new RuntimeException('Give --branch.'));
    }

    /*
    |--------------------------------------------------------------------------
    | Things matched by name (the new system already has its own)
    |--------------------------------------------------------------------------
    */

    private function users(): void
    {
        $typeCodes = $this->old->table('user_types')->pluck('code', 'id');
        $newTypes = DB::table('user_types')->pluck('id', 'code');
        $brought = 0;

        foreach ($this->old->table('users')->orderBy('id')->get() as $user) {
            $existing = DB::table('users')->whereRaw('LOWER(email) = ?', [strtolower((string) $user->email)])->value('id');

            if ($existing) {
                $this->userMap[$user->id] = (int) $existing;
                continue;
            }

            $code = $typeCodes[$user->user_type_id] ?? 'USER';
            $id = DB::table('users')->insertGetId([
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at,
                'password' => $user->password,
                'user_type_id' => $newTypes[$code] ?? $newTypes['USER'],
                'is_active' => $user->is_active,
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
                'deleted_at' => $user->deleted_at,
            ]);
            $this->userMap[$user->id] = $id;
            $brought++;

            DB::table('branch_users')->insert([
                'branch_id' => $this->branchId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // their details (custom ID, mobile...)
        foreach ($this->old->table('system_users')->get() as $row) {
            $userId = $this->userMap[$row->user_id] ?? null;
            if (!$userId || DB::table('system_users')->where('user_id', $userId)->orWhere('custom_id', $row->custom_id)->exists()) {
                continue;
            }
            $data = $this->only('system_users', (array) $row);
            unset($data['id']);
            $data['user_id'] = $userId;
            DB::table('system_users')->insert($data);
        }

        $this->report[] = ['users', count($this->userMap), $brought, (count($this->userMap) - $brought) . ' already here (same email)'];
    }

    private function grades(): void
    {
        $new = DB::table('grades')->get(['id', 'grade_name'])
            ->mapWithKeys(fn ($g) => [mb_strtolower(trim($g->grade_name)) => $g->id]);
        $added = 0;

        foreach ($this->old->table('grades')->get() as $grade) {
            $key = mb_strtolower(trim($grade->grade_name));
            if (!isset($new[$key])) {
                $new[$key] = DB::table('grades')->insertGetId([
                    'grade_name' => trim($grade->grade_name),
                    'is_active' => $grade->is_active,
                    'created_at' => $grade->created_at,
                    'updated_at' => $grade->updated_at,
                    'deleted_at' => $grade->deleted_at,
                ]);
                $added++;
            }
            $this->gradeMap[$grade->id] = $new[$key];
        }

        $this->report[] = ['grades', count($this->gradeMap), $added, 'matched by name'];
    }

    private function categories(): void
    {
        $new = DB::table('class_categories')->pluck('id', 'code');

        foreach ($this->old->table('class_categories')->get() as $category) {
            if (!isset($new[$category->code])) {
                $data = $this->only('class_categories', (array) $category);
                unset($data['id']);
                $new[$category->code] = DB::table('class_categories')->insertGetId($data);
            }
            $this->categoryMap[$category->id] = $new[$category->code];
        }
    }

    /** The bank lists were made separately: matched by bank name + branch code / name. */
    private function bankBranches(): void
    {
        $oldBanks = $this->old->table('banks')->pluck('bank_name', 'id');
        $newBanks = DB::table('banks')->get(['id', 'bank_name'])
            ->mapWithKeys(fn ($b) => [mb_strtolower(trim($b->bank_name)) => $b->id]);
        $newBranches = [];
        foreach (DB::table('bank_branches')->get(['id', 'bank_id', 'branch_code', 'branch_name']) as $b) {
            $newBranches[$b->bank_id . '|c|' . trim((string) $b->branch_code)] = $b->id;
            $newBranches[$b->bank_id . '|n|' . mb_strtolower(trim((string) $b->branch_name))] = $b->id;
        }

        $used = $this->old->table('teachers')->whereNotNull('bank_branch_id')->distinct()->pluck('bank_branch_id');
        foreach ($this->old->table('bank_branches')->whereIn('id', $used)->get() as $b) {
            $bank = $newBanks[mb_strtolower(trim((string) ($oldBanks[$b->bank_id] ?? '')))] ?? null;
            $this->bankBranchIds[$b->id] = $bank === null ? null
                : ($newBranches[$bank . '|c|' . trim((string) $b->branch_code)]
                    ?? $newBranches[$bank . '|n|' . mb_strtolower(trim((string) $b->branch_name))] ?? null);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Copy a table (old ID kept)
    |--------------------------------------------------------------------------
    */

    private function copy(string $table): void
    {
        if (!$this->old->getSchemaBuilder()->hasTable($table) || !Schema::hasTable($table)) {
            return;
        }

        $old = $this->old->table($table)->count();
        $brought = 0;
        $note = '';

        $this->old->table($table)->orderBy('id')->chunk(500, function ($rows) use ($table, &$brought, &$note) {
            $insert = [];

            foreach ($rows as $row) {
                $row = (array) $row;
                $data = $this->transform($table, $row, $note);

                if ($data !== null) {
                    $insert[] = $data;
                }
            }

            foreach (array_chunk($insert, 200) as $part) {
                DB::table($table)->insert($this->sameKeys($part));
            }
            $brought += count($insert);

            // after the rows of these tables are in
            if ($table === 'class_category_fees') {
                $this->feeOptions($insert);
            }
        });

        if ($old > 0) {
            $this->report[] = [$table, $old, $brought, $note];
        }
    }

    private function transform(string $table, array $row, string &$note): ?array
    {
        $original = $row;
        $data = $this->only($table, $row);

        foreach (self::USER_COLUMNS as $column) {
            if (array_key_exists($column, $data) && $data[$column] !== null) {
                $data[$column] = $this->userMap[$data[$column]] ?? null;
            }
        }

        if (Schema::hasColumn($table, 'branch_id') && !array_key_exists('branch_id', $data)) {
            $data['branch_id'] = $this->branchId;
        }

        switch ($table) {
            case 'teachers':
                if ($data['bank_branch_id'] !== null) {
                    $data['bank_branch_id'] = $this->bankBranchIds[$data['bank_branch_id']] ?? null;
                }
                break;

            case 'students':
            case 'student_classes':
                $data['grade_id'] = $this->gradeMap[$data['grade_id']] ?? $data['grade_id'];
                break;

            case 'class_category_fees':
                $data['class_category_id'] = $this->categoryMap[$data['class_category_id']] ?? $data['class_category_id'];
                $this->feeOf[$original['id']] = (float) $original['fee'];
                break;

            case 'exams':
                if (isset($data['class_category_id'])) {
                    $data['class_category_id'] = $this->categoryMap[$data['class_category_id']] ?? $data['class_category_id'];
                }
                break;

            case 'class_schedule_patterns':
                if ($original['start_date'] !== null && substr((string) $original['start_date'], 0, 10) >= $this->dropFrom) {
                    $this->droppedPatterns[$original['id']] = true;
                    $note = 'timetables from ' . $this->dropFrom . ' left out';

                    return null;
                }
                break;

            case 'class_schedules':
                return $this->classDay($data, $note);

            case 'payment_reasons':
                // the new system comes with these (same codes)
                if (DB::table('payment_reasons')->where('reason_code', $data['reason_code'])->exists()) {
                    $note = 'already here (same codes)';

                    return null;
                }
                unset($data['id']);
                break;

            case 'student_class_enrollments':
                $data['class_category_fee_option_id'] = $this->optionFor($original);
                break;

            case 'payment_split_snapshots':
                // the first system had no hall fee: all of it was the class fee
                $data['class_fee'] = $original['payment_amount'];
                $data['total_fee'] = $original['payment_amount'];
                $data['hall_fee'] = 0;
                break;
        }

        return $data;
    }

    private function classDay(array $data, string &$note): ?array
    {
        $date = substr((string) $data['class_date'], 0, 10);

        if ($date >= $this->dropFrom || isset($this->droppedPatterns[$data['class_schedule_pattern_id']])) {
            $note = 'class days from ' . $this->dropFrom . ' left out; past days closed';

            return null;
        }

        if ($date < $this->today) {
            if ($data['status'] === 'ongoing') {
                $data['status'] = 'completed';
            } elseif ($data['status'] === 'scheduled') {
                $data['status'] = 'cancelled';
                $data['cancel_reason'] = 'No attendance was marked.';
                $data['cancelled_at'] = $date . ' ' . ($data['end_time'] ?? '23:59:00');
            }
        }

        return $data;
    }

    /** The fee goes to a "Standard" option of each class fee (the new system keeps fees there). */
    private function feeOptions(array $fees): void
    {
        foreach ($fees as $fee) {
            $this->defaultOption[$fee['id']] = DB::table('class_category_fee_options')->insertGetId([
                'class_category_fee_id' => $fee['id'],
                'label' => 'Standard',
                'fee' => $this->feeOf[$fee['id']] ?? 0,
                'is_default' => true,
                'is_active' => true,
                'created_at' => $fee['created_at'] ?? now(),
                'updated_at' => $fee['updated_at'] ?? now(),
            ]);
        }
    }

    /** A student with his own fee (custom_fee) gets a "Custom" option of that fee. */
    private function optionFor(array $enrollment): ?int
    {
        $feeId = $enrollment['class_category_fee_id'];
        $default = $this->defaultOption[$feeId] ?? null;
        $custom = $enrollment['custom_fee'] ?? null;

        if ($custom === null || $custom === '' || abs((float) $custom - ($this->feeOf[$feeId] ?? 0)) < 0.005) {
            return $default;
        }

        $label = 'Custom ' . number_format((float) $custom, 2);
        $existing = DB::table('class_category_fee_options')
            ->where('class_category_fee_id', $feeId)->where('label', $label)->value('id');

        return $existing ?: DB::table('class_category_fee_options')->insertGetId([
            'class_category_fee_id' => $feeId,
            'label' => $label,
            'fee' => (float) $custom,
            'is_default' => false,
            'is_active' => true,
            'note' => $enrollment['custom_fee_reason'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | The rest
    |--------------------------------------------------------------------------
    */

    /** Old permanent cards (printed / downloaded) -> card downloads (a new one is then a replacement). */
    private function cardDownloads(): void
    {
        if (!$this->old->getSchemaBuilder()->hasTable('student_id_cards')) {
            return;
        }

        $rows = $this->old->table('student_id_cards')->whereNull('deleted_at')->orderBy('id')->get()
            ->map(fn ($card) => [
                'student_id' => $card->student_id,
                'branch_id' => $this->branchId,
                'user_id' => null,
                'admission_payment_id' => null,
                'created_at' => $card->downloaded_at ?? $card->created_at,
                'updated_at' => $card->updated_at,
            ])->all();

        foreach (array_chunk($rows, 200) as $part) {
            DB::table('student_id_card_downloads')->insert($part);
        }

        $this->report[] = ['student_id_cards', count($rows), count($rows), 'as ID card downloads'];
    }

    private function receiptCounter(): void
    {
        $old = (int) $this->old->table('receipt_counters')->max('last_number');
        $row = DB::table('receipt_counters')->first();

        if (!$row) {
            DB::table('receipt_counters')->insert(['last_number' => $old, 'created_at' => now(), 'updated_at' => now()]);
        } elseif ((int) $row->last_number < $old) {
            DB::table('receipt_counters')->where('id', $row->id)->update(['last_number' => $old, 'updated_at' => now()]);
        }

        $this->report[] = ['receipt_counters', 1, 1, 'next receipt after ' . $old];
    }

    private function teacherBranches(): void
    {
        $rows = DB::table('teachers')->pluck('id')->map(fn ($id) => [
            'teacher_id' => $id, 'branch_id' => $this->branchId, 'created_at' => now(), 'updated_at' => now(),
        ])->all();

        foreach (array_chunk($rows, 200) as $part) {
            DB::table('teacher_branches')->insert($part);
        }
    }

    /** Counts and money must match the old database. */
    private function check(): array
    {
        $problems = [];

        foreach (['students', 'teachers', 'student_classes', 'student_class_enrollments', 'payments', 'student_attendances', 'temporary_id_cards', 'admission_payments'] as $table) {
            if (!$this->old->getSchemaBuilder()->hasTable($table)) {
                continue;
            }
            $old = $this->old->table($table)->count();
            $new = DB::table($table)->count();
            if ($old !== $new) {
                $problems[] = "{$table}: old {$old}, now {$new}";
            }
        }

        $money = fn ($db) => round((float) $db->table('payments')->whereNull('deleted_at')->where('status', 'completed')->sum('amount'), 2);
        if ($money($this->old) !== $money(DB::connection())) {
            $problems[] = 'payments total: old ' . $money($this->old) . ', now ' . $money(DB::connection());
        }

        $attended = $this->old->table('student_attendances')->whereNull('deleted_at')->distinct()->pluck('class_schedule_id');
        $missing = $attended->diff(DB::table('class_schedules')->whereIn('id', $attended)->pluck('id'));
        if ($missing->isNotEmpty()) {
            $problems[] = 'attendance on class days that were left out: ' . $missing->count();
        }

        $this->report[] = ['payments total (completed)', number_format($money($this->old), 2), number_format($money(DB::connection()), 2), 'must be the same'];

        return $problems;
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    /** @var array<string, array<string, true>> */
    private array $columns = [];

    /** The old row's columns the new table also has. */
    private function only(string $table, array $row): array
    {
        $this->columns[$table] ??= array_flip(array_diff(Schema::getColumnListing($table), ['active_month_lock']));

        return array_intersect_key($row, $this->columns[$table]);
    }

    /** One insert needs the same keys in every row. */
    private function sameKeys(array $rows): array
    {
        $keys = [];
        foreach ($rows as $row) {
            $keys += array_fill_keys(array_keys($row), null);
        }

        return array_map(fn ($row) => array_merge($keys, $row), $rows);
    }
}
