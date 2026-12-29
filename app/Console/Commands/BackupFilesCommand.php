<?php

namespace App\Console\Commands;

use App\Models\BackupLog;
use App\Services\Backup\FileBackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Daily (2:45 AM): student photos and uploaded files -> Cloudflare R2.
 * Only new or changed files are sent. Does nothing until BACKUP_R2_* is set.
 */
class BackupFilesCommand extends Command
{
    protected $signature = 'backup:files';

    protected $description = 'Back up student photos and uploaded files to Cloudflare R2 (new and changed files only)';

    public function handle(FileBackupService $files): int
    {
        if (! FileBackupService::configured()) {
            $this->warn('The photo backup is not set up yet (BACKUP_R2_* settings). Nothing done.');

            return self::SUCCESS;
        }

        $log = BackupLog::create([
            'action' => 'files',
            'status' => 'pending',
            'user_agent' => 'Laravel Scheduler',
            'message' => 'Photo backup started.',
            'started_at' => now(),
        ]);

        try {
            $folder = FileBackupService::folder();
            $this->info("Backing up photos and uploads to R2 ({$folder}/)...");

            $s = $files->backup();

            $message = sprintf(
                'Photos backup OK: %d new, %d changed, %d unchanged, %d moved to trash, %s sent, %d old trash days removed.',
                $s['uploaded'], $s['updated'], $s['unchanged'], $s['trashed'], self::size($s['bytes']), $s['pruned']
            );

            if ($s['warnings']) {
                $message .= ' Warning: ' . implode(' ', $s['warnings']);
                foreach ($s['warnings'] as $w) {
                    $this->warn($w);
                }
            }

            $log->update(['status' => 'success', 'file_name' => "r2:{$folder}/", 'message' => $message, 'completed_at' => now()]);
            $this->info($message);

            return self::SUCCESS;
        } catch (Throwable $e) {
            Log::error('Photo backup failed', ['error' => $e->getMessage()]);

            $log->update([
                'status' => 'failed',
                'message' => 'Photo backup failed: ' . mb_substr($e->getMessage(), 0, 500),
                'completed_at' => now(),
            ]);

            try {
                app(\App\Services\System\SystemHealthMailer::class)->alertProblems();
            } catch (Throwable $mailError) {
                Log::warning('Photo backup failure alert email failed', ['error' => $mailError->getMessage()]);
            }

            $this->error('Photo backup failed: ' . $e->getMessage());

            return self::FAILURE;
        }
    }

    public static function size(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1) . ' MB' : round($bytes / 1024) . ' KB';
    }
}
