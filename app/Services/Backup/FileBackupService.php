<?php

namespace App\Services\Backup;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\FileAttributes;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Photos and uploaded files -> a private Cloudflare R2 bucket (disk "backup_r2").
 *
 * The bucket keeps one copy of what the server has now, so each night only
 * new or changed files are sent:
 *
 *   {folder}/current/storage/...   storage/app      (student photos, uploads)
 *   {folder}/current/uploads/...   public/uploads   (photos from Excel imports)
 *   {folder}/trash/{date}/...      files deleted or replaced on the server,
 *                                  kept keep_days, then removed
 *   {folder}/manifest/{root}.json  each file's size and time on the server,
 *                                  so unchanged files are never sent again
 *
 * Nothing on the server is ever deleted by this class. Temp folders and the
 * Firebase key are left out. If a folder looks empty or most files seem gone
 * (for example a volume that is not mounted), nothing is moved to the trash.
 */
class FileBackupService
{
    public const DISK = 'backup_r2';

    /** Folders under storage/app that are never backed up (temp files, secrets). */
    public const EXCLUDE = ['backup-temp', 'class-imports', 'livewire-tmp', 'firebase', 'framework'];

    /** Never move more than this share of a folder's files to the trash in one run. */
    private const MAX_TRASH_SHARE = 0.5;

    private const MAX_TRASH_ALWAYS_OK = 20;

    public static function configured(): bool
    {
        $c = config('filesystems.disks.' . self::DISK, []);

        return filled($c['key'] ?? null) && filled($c['secret'] ?? null)
            && filled($c['bucket'] ?? null) && filled($c['endpoint'] ?? null);
    }

    /** This institute's folder in the bucket (BACKUP_R2_FOLDER, else the site's host). */
    public static function folder(): string
    {
        $folder = (string) config('services.backup_files.folder');
        if ($folder === '') {
            $folder = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        }

        $folder = Str::lower(trim($folder, " /"));

        if (! preg_match('/^[a-z0-9][a-z0-9._-]{0,62}$/', $folder)) {
            throw new RuntimeException('Set BACKUP_R2_FOLDER to a short name for this institute, e.g. savidya.');
        }

        return $folder;
    }

    /** @return array<string, string> name => local folder */
    public function roots(): array
    {
        return [
            'storage' => storage_path('app'),
            'uploads' => public_path('uploads'),
        ];
    }

    /**
     * Send new and changed files; move files gone from the server to the
     * trash; remove trash older than keep_days.
     *
     * @return array{uploaded: int, updated: int, unchanged: int, trashed: int, bytes: int, pruned: int, warnings: list<string>}
     */
    public function backup(): array
    {
        $disk = $this->disk();
        $folder = self::folder();
        $today = now()->timezone('Asia/Colombo')->toDateString();
        $stats = ['uploaded' => 0, 'updated' => 0, 'unchanged' => 0, 'trashed' => 0, 'bytes' => 0, 'pruned' => 0, 'warnings' => []];

        foreach ($this->roots() as $name => $dir) {
            if (! is_dir($dir)) {
                continue; // e.g. no public/uploads on this site
            }

            $local = $this->localFiles($name, $dir);
            $remote = $this->remoteFiles($disk, "{$folder}/current/{$name}");
            $manifest = $this->manifest($disk, $folder, $name);
            $next = [];

            foreach ($local as $rel => $file) {
                $target = "{$folder}/current/{$name}/{$rel}";
                $have = $remote[$rel] ?? null;
                $was = $manifest[$rel] ?? null;

                // Same size in the bucket and same size + time as when it was sent.
                if ($have !== null && $have['size'] === $file['size'] && $was !== null
                    && (int) $was[0] === $file['size'] && (int) $was[1] === $file['mtime']) {
                    $next[$rel] = $was;
                    $stats['unchanged']++;

                    continue;
                }

                if ($have !== null) {
                    $disk->copy($target, "{$folder}/trash/{$today}/{$name}/{$rel}");
                }

                $this->upload($disk, $file['path'], $target);
                $next[$rel] = [$file['size'], $file['mtime']];
                $stats[$have === null ? 'uploaded' : 'updated']++;
                $stats['bytes'] += $file['size'];
            }

            $gone = array_diff_key($remote, $local);

            if ($gone && ! $this->safeToTrash(count($gone), count($remote), count($local))) {
                $stats['warnings'][] = sprintf(
                    '%s: %d of %d backed-up files are missing on the server, so none were removed from the backup. Check the volume is mounted.',
                    $name, count($gone), count($remote)
                );

                // Keep them in the manifest too: they are still in the backup.
                foreach (array_keys($gone) as $rel) {
                    $next[$rel] = $manifest[$rel] ?? [$remote[$rel]['size'], 0];
                }
            } else {
                foreach (array_keys($gone) as $rel) {
                    $disk->move("{$folder}/current/{$name}/{$rel}", "{$folder}/trash/{$today}/{$name}/{$rel}");
                    $stats['trashed']++;
                }
            }

            ksort($next);
            $disk->put("{$folder}/manifest/{$name}.json", json_encode($next, JSON_UNESCAPED_SLASHES));
        }

        $stats['pruned'] = $this->pruneTrash($disk, $folder);

        return $stats;
    }

    /**
     * Copy the backup back to this server. Only adds missing files (or, with
     * $overwrite, replaces ones of a different size); never deletes anything.
     *
     * @return array{restored: int, skipped: int, bytes: int}
     */
    public function restore(?string $only = null, bool $overwrite = false, ?string $fromFolder = null): array
    {
        $disk = $this->disk();
        $folder = $fromFolder !== null ? Str::lower(trim($fromFolder, ' /')) : self::folder();
        $stats = ['restored' => 0, 'skipped' => 0, 'bytes' => 0];

        foreach ($this->roots() as $name => $dir) {
            if ($only !== null && $only !== $name) {
                continue;
            }

            $manifest = $this->manifest($disk, $folder, $name);

            foreach ($this->remoteFiles($disk, "{$folder}/current/{$name}") as $rel => $file) {
                if (str_contains($rel, '..') || str_starts_with($rel, '/')) {
                    continue;
                }

                $path = $dir . '/' . $rel;

                if (is_file($path) && (! $overwrite || filesize($path) === $file['size'])) {
                    $stats['skipped']++;

                    continue;
                }

                if (! is_dir(dirname($path))) {
                    mkdir(dirname($path), 0775, true);
                }

                $in = $disk->readStream("{$folder}/current/{$name}/{$rel}");
                $out = fopen($path, 'wb');
                stream_copy_to_stream($in, $out);
                fclose($out);
                if (is_resource($in)) {
                    fclose($in);
                }

                // Same time as when it was backed up, so the next backup does not send it again.
                $mtime = (int) ($manifest[$rel][1] ?? 0);
                @touch($path, $mtime > 0 ? $mtime : $file['mtime']);
                $this->ownLike($path, $dir);

                $stats['restored']++;
                $stats['bytes'] += $file['size'];
            }
        }

        return $stats;
    }

    private function disk(): Filesystem
    {
        if (! self::configured()) {
            throw new RuntimeException('The photo backup is not set up (BACKUP_R2_* settings).');
        }

        return Storage::disk(self::DISK);
    }

    /** @return array<string, array{path: string, size: int, mtime: int}> */
    private function localFiles(string $name, string $dir): array
    {
        $files = [];
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );

        foreach ($it as $f) {
            if ($f->isLink() || ! $f->isFile()) {
                continue;
            }

            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1));
            $parts = explode('/', $rel);

            if ($name === 'storage' && in_array($parts[0], self::EXCLUDE, true)) {
                continue;
            }

            if (str_starts_with(end($parts), '.')) {
                continue; // .gitignore and other hidden files
            }

            $files[$rel] = ['path' => $f->getPathname(), 'size' => (int) $f->getSize(), 'mtime' => (int) $f->getMTime()];
        }

        return $files;
    }

    /** @return array<string, array{size: int, mtime: int}> */
    private function remoteFiles(Filesystem $disk, string $prefix): array
    {
        $files = [];

        foreach ($disk->getDriver()->listContents($prefix, true) as $item) {
            if (! $item instanceof FileAttributes) {
                continue;
            }

            $rel = substr($item->path(), strlen($prefix) + 1);
            $files[$rel] = ['size' => (int) $item->fileSize(), 'mtime' => (int) $item->lastModified()];
        }

        return $files;
    }

    /** @return array<string, array{0: int, 1: int}> rel => [size, mtime on the server] */
    private function manifest(Filesystem $disk, string $folder, string $name): array
    {
        $path = "{$folder}/manifest/{$name}.json";

        if (! $disk->exists($path)) {
            return [];
        }

        $data = json_decode((string) $disk->get($path), true);

        return is_array($data) ? $data : [];
    }

    private function upload(Filesystem $disk, string $local, string $target): void
    {
        $stream = fopen($local, 'rb');

        try {
            $disk->writeStream($target, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    private function safeToTrash(int $gone, int $remote, int $local): bool
    {
        if ($local === 0) {
            return false; // the folder is empty here: most likely not mounted
        }

        return $gone <= self::MAX_TRASH_ALWAYS_OK || $gone <= $remote * self::MAX_TRASH_SHARE;
    }

    private function pruneTrash(Filesystem $disk, string $folder): int
    {
        $keep = max(1, (int) config('services.backup_files.keep_days', 14));
        $oldest = now()->timezone('Asia/Colombo')->subDays($keep)->toDateString();
        $pruned = 0;

        foreach ($disk->directories("{$folder}/trash") as $dir) {
            $day = basename($dir);

            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) && $day < $oldest) {
                $disk->deleteDirectory($dir);
                $pruned++;
            }
        }

        return $pruned;
    }

    /** When run as root (Coolify terminal), give restored files to the app's user. */
    private function ownLike(string $path, string $dir): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            @chown($path, fileowner($dir));
            @chgrp($path, filegroup($dir));

            for ($d = dirname($path); strlen($d) > strlen($dir); $d = dirname($d)) {
                @chown($d, fileowner($dir));
                @chgrp($d, filegroup($dir));
            }
        }
    }
}
