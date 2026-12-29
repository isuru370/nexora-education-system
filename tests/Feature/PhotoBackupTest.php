<?php

namespace Tests\Feature;

use App\Models\BackupLog;
use App\Services\Backup\FileBackupService;
use App\Services\System\SystemHealthService;
use Illuminate\Filesystem\Filesystem as Files;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * backup:files / backup:restore-files: photos and uploads to a private R2
 * bucket, one copy of what the server has, only new or changed files sent,
 * deleted files kept 14 days in the trash, nothing on the server deleted.
 */
class PhotoBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private string $storage;

    private string $uploads;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = sys_get_temp_dir() . '/nx-photo-backup-' . uniqid();
        $this->storage = $this->root . '/storage/app';
        $this->uploads = $this->root . '/public/uploads';
        (new Files)->ensureDirectoryExists($this->storage . '/public/students');
        (new Files)->ensureDirectoryExists($this->uploads . '/students');
        $this->app->useStoragePath($this->root . '/storage');
        $this->app->usePublicPath($this->root . '/public');

        config([
            'app.url' => 'https://savidya.nexorait.lk',
            'filesystems.disks.backup_r2.key' => 'k',
            'filesystems.disks.backup_r2.secret' => 's',
            'filesystems.disks.backup_r2.bucket' => 'nexora-backups',
            'filesystems.disks.backup_r2.endpoint' => 'https://acc.r2.cloudflarestorage.com',
            'services.backup_files.folder' => 'savidya',
            'services.backup_files.keep_days' => 14,
        ]);
        Storage::fake('backup_r2');

        $this->putFile('storage', 'public/students/ST-0001.jpg', 'photo-1');
        $this->putFile('storage', 'public/students/ST-0002.jpg', 'photo-22');
        $this->putFile('uploads', 'students/old-import.jpg', 'imported');
        // Never backed up
        $this->putFile('storage', 'backup-temp/db.sql', 'dump');
        $this->putFile('storage', 'class-imports/x.txt', 'tmp');
        $this->putFile('storage', 'firebase/service-account.json', '{"private_key":"secret"}');
        $this->putFile('storage', 'public/.gitignore', '*');
    }

    protected function tearDown(): void
    {
        (new Files)->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function putFile(string $root, string $rel, string $body, ?int $mtime = null): string
    {
        $path = ($root === 'storage' ? $this->storage : $this->uploads) . '/' . $rel;
        (new Files)->ensureDirectoryExists(dirname($path));
        file_put_contents($path, $body);
        if ($mtime !== null) {
            touch($path, $mtime);
        }

        return $path;
    }

    private function r2()
    {
        return Storage::disk('backup_r2');
    }

    public function test_first_run_sends_photos_and_uploads_but_not_temp_files_or_secrets(): void
    {
        $this->artisan('backup:files')->assertSuccessful();

        $r2 = $this->r2();
        $r2->assertExists('savidya/current/storage/public/students/ST-0001.jpg');
        $r2->assertExists('savidya/current/storage/public/students/ST-0002.jpg');
        $r2->assertExists('savidya/current/uploads/students/old-import.jpg');
        $this->assertSame('photo-1', $r2->get('savidya/current/storage/public/students/ST-0001.jpg'));

        foreach (['backup-temp/db.sql', 'class-imports/x.txt', 'firebase/service-account.json', 'public/.gitignore'] as $never) {
            $r2->assertMissing('savidya/current/storage/' . $never);
        }

        $log = BackupLog::query()->where('action', 'files')->latest('id')->first();
        $this->assertSame('success', $log->status);
        $this->assertStringContainsString('3 new', $log->message);
        $this->assertSame('r2:savidya/', $log->file_name);
    }

    public function test_the_next_run_only_sends_new_and_changed_files(): void
    {
        $this->artisan('backup:files')->assertSuccessful();

        $this->putFile('storage', 'public/students/ST-0003.jpg', 'new-student');
        $this->putFile('storage', 'public/students/ST-0001.jpg', 'photo-1-retaken', time() + 60);

        $stats = app(FileBackupService::class)->backup();

        $this->assertSame(1, $stats['uploaded']);
        $this->assertSame(1, $stats['updated']);
        $this->assertSame(2, $stats['unchanged']);
        $this->assertSame('photo-1-retaken', $this->r2()->get('savidya/current/storage/public/students/ST-0001.jpg'));

        // The old photo is kept in today's trash.
        $today = now()->timezone('Asia/Colombo')->toDateString();
        $this->assertSame('photo-1', $this->r2()->get("savidya/trash/{$today}/storage/public/students/ST-0001.jpg"));

        // Nothing changed: nothing sent.
        $again = app(FileBackupService::class)->backup();
        $this->assertSame(0, $again['uploaded'] + $again['updated']);
        $this->assertSame(0, $again['bytes']);
    }

    public function test_a_server_clock_ahead_of_r2_does_not_resend_everything(): void
    {
        $this->putFile('storage', 'public/students/ST-0001.jpg', 'photo-1', time() + 3600);
        $this->artisan('backup:files')->assertSuccessful();

        $stats = app(FileBackupService::class)->backup();

        $this->assertSame(0, $stats['uploaded'] + $stats['updated']);
        $this->assertSame(3, $stats['unchanged']);
    }

    public function test_a_deleted_photo_goes_to_the_trash_and_old_trash_is_removed(): void
    {
        $this->artisan('backup:files')->assertSuccessful();
        unlink($this->storage . '/public/students/ST-0002.jpg');

        $stats = app(FileBackupService::class)->backup();
        $today = now()->timezone('Asia/Colombo')->toDateString();

        $this->assertSame(1, $stats['trashed']);
        $this->r2()->assertMissing('savidya/current/storage/public/students/ST-0002.jpg');
        $this->r2()->assertExists("savidya/trash/{$today}/storage/public/students/ST-0002.jpg");

        // 15 days later the trash day is gone; current photos stay.
        $this->travel(15)->days();
        $later = app(FileBackupService::class)->backup();

        $this->assertSame(1, $later['pruned']);
        $this->r2()->assertMissing("savidya/trash/{$today}/storage/public/students/ST-0002.jpg");
        $this->r2()->assertExists('savidya/current/storage/public/students/ST-0001.jpg');
    }

    public function test_an_empty_or_unmounted_folder_never_empties_the_backup(): void
    {
        for ($i = 10; $i < 40; $i++) {
            $this->putFile('storage', "public/students/ST-00{$i}.jpg", "p{$i}");
        }
        $this->artisan('backup:files')->assertSuccessful();

        // The volume is not mounted: storage/app is empty.
        (new Files)->cleanDirectory($this->storage);

        $stats = app(FileBackupService::class)->backup();

        $this->assertSame(0, $stats['trashed']);
        $this->assertNotEmpty($stats['warnings']);
        $this->r2()->assertExists('savidya/current/storage/public/students/ST-0010.jpg');

        // Most files gone at once is refused too.
        $this->putFile('storage', 'public/students/ST-0010.jpg', 'p10');
        $stats = app(FileBackupService::class)->backup();
        $this->assertSame(0, $stats['trashed']);
        $this->r2()->assertExists('savidya/current/storage/public/students/ST-0011.jpg');

        $this->artisan('backup:files')->assertSuccessful();
        $this->assertStringContainsString('Warning:', BackupLog::query()->where('action', 'files')->latest('id')->value('message'));
    }

    public function test_restore_adds_missing_files_and_deletes_nothing(): void
    {
        $this->artisan('backup:files')->assertSuccessful();

        unlink($this->storage . '/public/students/ST-0001.jpg');
        unlink($this->uploads . '/students/old-import.jpg');
        $this->putFile('storage', 'public/students/ST-0002.jpg', 'changed-here');
        $this->putFile('storage', 'public/students/only-here.jpg', 'local-only');

        $this->artisan('backup:restore-files', ['--force' => true])
            ->expectsOutputToContain('Restored 2 files')
            ->assertSuccessful();

        $this->assertSame('photo-1', file_get_contents($this->storage . '/public/students/ST-0001.jpg'));
        $this->assertSame('imported', file_get_contents($this->uploads . '/students/old-import.jpg'));
        $this->assertSame('changed-here', file_get_contents($this->storage . '/public/students/ST-0002.jpg'));
        $this->assertFileExists($this->storage . '/public/students/only-here.jpg');

        // --overwrite replaces ones that differ.
        $this->artisan('backup:restore-files', ['--force' => true, '--overwrite' => true, '--only' => 'storage'])->assertSuccessful();
        $this->assertSame('photo-22', file_get_contents($this->storage . '/public/students/ST-0002.jpg'));

        // Restored files are not sent again; only the local-only one is new.
        $stats = app(FileBackupService::class)->backup();
        $this->assertSame(1, $stats['uploaded']);
        $this->assertSame(0, $stats['updated']);
        $this->assertSame(3, $stats['unchanged']);
    }

    public function test_restore_into_a_new_server_from_another_folder(): void
    {
        $this->artisan('backup:files')->assertSuccessful();
        (new Files)->cleanDirectory($this->storage);
        config(['services.backup_files.folder' => 'new-server']);

        $this->artisan('backup:restore-files', ['--force' => true, '--from' => 'savidya'])->assertSuccessful();

        $this->assertFileExists($this->storage . '/public/students/ST-0001.jpg');
    }

    public function test_each_institute_has_its_own_folder(): void
    {
        config(['services.backup_files.folder' => null, 'app.url' => 'https://success.nexorait.lk']);
        $this->assertSame('success.nexorait.lk', FileBackupService::folder());

        config(['services.backup_files.folder' => '../other']);
        $this->artisan('backup:files')->assertFailed();
        $this->assertSame('failed', BackupLog::query()->where('action', 'files')->latest('id')->value('status'));
    }

    public function test_not_set_up_does_nothing(): void
    {
        config(['filesystems.disks.backup_r2.key' => null]);

        $this->artisan('backup:files')->expectsOutputToContain('not set up')->assertSuccessful();
        $this->assertSame(0, BackupLog::query()->where('action', 'files')->count());

        $checks = collect(app(SystemHealthService::class)->snapshot()['checks'])->pluck('key');
        $this->assertNotContains('files_backup', $checks);
    }

    public function test_system_health_shows_the_photo_backup(): void
    {
        $check = fn () => collect(app(SystemHealthService::class)->snapshot()['checks'])->firstWhere('key', 'files_backup');

        $this->assertSame('warn', $check()['status']);

        $this->artisan('backup:files')->assertSuccessful();
        $this->assertSame('ok', $check()['status']);

        $this->travel(27)->hours();
        $this->assertSame('fail', $check()['status']);
    }

    public function test_the_endpoint_works_without_https(): void
    {
        $endpoint = function (?string $value) {
            putenv($value === null ? 'BACKUP_R2_ENDPOINT' : "BACKUP_R2_ENDPOINT={$value}");
            $_ENV['BACKUP_R2_ENDPOINT'] = $_SERVER['BACKUP_R2_ENDPOINT'] = $value;
            if ($value === null) {
                unset($_ENV['BACKUP_R2_ENDPOINT'], $_SERVER['BACKUP_R2_ENDPOINT']);
            }

            return (require config_path('filesystems.php'))['disks']['backup_r2']['endpoint'];
        };

        $this->assertSame('https://acc.r2.cloudflarestorage.com', $endpoint('acc.r2.cloudflarestorage.com'));
        $this->assertSame('https://acc.r2.cloudflarestorage.com', $endpoint(' acc.r2.cloudflarestorage.com/ '));
        $this->assertSame('https://acc.r2.cloudflarestorage.com', $endpoint('https://acc.r2.cloudflarestorage.com'));
        $this->assertSame('http://127.0.0.1:9000', $endpoint('http://127.0.0.1:9000'));
        $this->assertNull($endpoint(''));
        $endpoint(null);
    }

    public function test_it_is_scheduled_after_the_database_backup(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('backup:files')->assertSuccessful();
    }
}
