<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DRIVER', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been setup for each driver as an example of the required options.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app'),
            // Laravel 9+ returns false on a failed write unless this is on;
            // the upload code expects an exception (as on Laravel 8)
            'throw' => true,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw' => true,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
        ],

        // Photos / uploaded files backup (php artisan backup:files): a private
        // Cloudflare R2 bucket (S3 compatible). Each institute uses its own
        // folder in the bucket (BACKUP_R2_FOLDER). Never made public.
        'backup_r2' => [
            'driver' => 's3',
            'key' => env('BACKUP_R2_ACCESS_KEY'),
            'secret' => env('BACKUP_R2_SECRET_KEY'),
            'region' => env('BACKUP_R2_REGION', 'auto'),
            'bucket' => env('BACKUP_R2_BUCKET'),
            // "xxxx.r2.cloudflarestorage.com" works too: https:// is added if missing.
            'endpoint' => (function (?string $url) {
                $url = trim((string) $url, " /");

                return $url === '' ? null : (preg_match('#^https?://#i', $url) ? $url : 'https://' . $url);
            })(env('BACKUP_R2_ENDPOINT')),
            'use_path_style_endpoint' => true,
            // R2 has no per-file permissions (ACLs); the bucket itself is private.
            'retain_visibility' => false,
            'throw' => true,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
