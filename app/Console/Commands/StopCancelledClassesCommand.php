<?php

namespace App\Console\Commands;

use App\Services\Web\ClassSchedule\ClassAutoStopService;
use App\Support\ClassAutoStopRule;
use Illuminate\Console\Command;

/**
 * Nightly: stop the classes whose last N class days in a row were cancelled
 * (Academic > Stopped Classes; N = the setting there, default 8, 0 = off).
 */
class StopCancelledClassesCommand extends Command
{
    protected $signature = 'classes:stop-cancelled {--dry-run : List the classes that would be stopped, change nothing}';

    protected $description = 'Stop classes whose last class days in a row were all cancelled';

    public function handle(ClassAutoStopService $service): int
    {
        if (ClassAutoStopRule::days() < 1) {
            $this->info('Off (Stopped Classes setting is 0).');

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $rows = $service->run(null, true)->map(fn ($c) => [
                $c->student_class_id,
                \Illuminate\Support\Facades\DB::table('student_classes')->where('id', $c->student_class_id)->value('class_name'),
                $c->first . ' - ' . $c->last,
                $c->last_held ?? 'never',
            ]);
            $this->table(['ID', 'Class', 'Cancelled class days', 'Last held'], $rows->all());
            $this->info($rows->count() . ' class(es) would be stopped. Nothing was changed.');

            return self::SUCCESS;
        }

        $stopped = $service->run();
        $this->info('Stopped ' . $stopped->count() . ' class(es) after ' . ClassAutoStopRule::days() . ' cancelled class days in a row.');

        return self::SUCCESS;
    }
}
