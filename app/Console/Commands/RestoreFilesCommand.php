<?php

namespace App\Console\Commands;

use App\Services\Backup\FileBackupService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Copy the photo backup from Cloudflare R2 back to this server, e.g. after a
 * disk problem or when moving to a new server. Only adds files that are
 * missing here; never deletes anything.
 *
 *   php artisan backup:restore-files
 *   php artisan backup:restore-files --only=storage --overwrite
 *   php artisan backup:restore-files --from=savidya     (another folder in the bucket)
 */
class RestoreFilesCommand extends Command
{
    protected $signature = 'backup:restore-files
        {--only= : storage or uploads}
        {--overwrite : also replace files here that differ from the backup}
        {--from= : the folder in the bucket (default: this site\'s folder)}
        {--force : do not ask}';

    protected $description = 'Restore student photos and uploaded files from the Cloudflare R2 backup (adds missing files, deletes nothing)';

    public function handle(FileBackupService $files): int
    {
        if (! FileBackupService::configured()) {
            $this->error('The photo backup is not set up (BACKUP_R2_* settings).');

            return self::FAILURE;
        }

        $only = $this->option('only');
        if ($only !== null && ! in_array($only, ['storage', 'uploads'], true)) {
            $this->error('--only must be storage or uploads.');

            return self::FAILURE;
        }

        try {
            $folder = $this->option('from') ?: FileBackupService::folder();
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $what = $this->option('overwrite') ? 'add missing files and replace different ones' : 'add missing files only';
        if (! $this->option('force') && ! $this->confirm("Restore from R2 folder \"{$folder}/\" to this server ({$what})? Nothing is deleted.", true)) {
            return self::SUCCESS;
        }

        try {
            $s = $files->restore($only, (bool) $this->option('overwrite'), $this->option('from'));
        } catch (Throwable $e) {
            $this->error('Restore failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Restored %d files (%s); %d were already here.', $s['restored'], BackupFilesCommand::size($s['bytes']), $s['skipped']));

        return self::SUCCESS;
    }
}
