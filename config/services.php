<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // The institute's own SMS account: payment, attendance, schedule, reminders.
    // SMS_PROVIDER = chatbiz (SMS_USER_ID + SMS_API_KEY) or sendlk (SMS_API_KEY = API token).
    'sms' => [
        'provider' => env('SMS_PROVIDER', 'chatbiz'),
        'base_url' => env('SMS_BASE_URL'),
        'user_id' => env('SMS_USER_ID'),
        'api_key' => env('SMS_API_KEY'),
        'sender_id' => env('SMS_SENDER_ID'),

        // Bulk SMS page: the price of one SMS (Rs.)
        'price' => (float) env('SMS_PRICE', 0.70),

        // One SMS to the parent on registration (admission + portal login)
        'registration_sms' => env('SMS_ON_REGISTRATION', true),
    ],

    // NexoraIT's ChatBiz account (same on every institute): login / password SMS
    // (student registration + parent portal login, teacher and staff logins).
    // Empty SMS_SYSTEM_API_KEY = the institute account above is used.
    'sms_system' => [
        'provider' => 'chatbiz',
        'base_url' => env('SMS_SYSTEM_BASE_URL'),
        'user_id' => env('SMS_SYSTEM_USER_ID'),
        'api_key' => env('SMS_SYSTEM_API_KEY'),
        'sender_id' => env('SMS_SYSTEM_SENDER_ID'),
    ],

    // ✅ Add this block for image URLs
    'image' => [
        'base_url' => env('IMAGE_BASE_URL'),
    ],

    'parent_hub' => [

        'url' => env('PARENT_HUB_URL'),

        'secret' => env('PARENT_HUB_SECRET'),

        // Parent app download link added to the registration SMS (optional)
        'app_link' => env('PARENT_APP_LINK'),

    ],

    'institute' => [

        // not used: the Parent Hub gives the code (ParentHubService::savedCode)
        'code' => env('INSTITUTE_CODE'),

        'name' => env('INSTITUTE_NAME'),

        // Path under public/ (or a full URL) - sent to the Parent Hub
        'logo' => env('INSTITUTE_LOGO'),

        'tagline' => env('INSTITUTE_TAGLINE'),

        // App name on the phone ("MihisaraEdu"). Empty = first word + "Edu".
        'short_name' => env('INSTITUTE_SHORT_NAME'),

        'contact_email' => env('CONTACT_EMAIL'),

        'contact_mobile' => env('CONTACT_MOBILE'),

    ],

    // Nexora IT (the app developer): shown on the public /privacy-policy page
    'nexora' => [
        'support_email' => env('NEXORA_SUPPORT_EMAIL'),

        // Staff app "Send Feedback" is emailed here (empty = do not email)
        'feedback_email' => env('NEXORA_FEEDBACK_EMAIL', 'info@nexorait.lk'),

        // System Health emails (empty = no emails). Set it on the monitor
        // site (edu.nexorait.lk) only: one email for all institutes.
        'monitor_email' => env('NEXORA_MONITOR_EMAIL', ''),

        // Super Admin > System Health page (off on the public demo site)
        'health_page' => (bool) env('NEXORA_HEALTH_PAGE', true),

        // The same secret on every institute: /api/system-health answers
        // only with it (empty = 404)
        'monitor_key' => env('NEXORA_MONITOR_KEY', ''),

        // Monitor site only (edu.nexorait.lk/nexora-monitor):
        // its own password (not a user login) and the institutes to watch,
        // "Success Academy=https://successedu.nexorait.lk, Sigma=https://..."
        'monitor_password' => env('NEXORA_MONITOR_PASSWORD', ''),
        'monitor_sites' => env('NEXORA_MONITOR_SITES', ''),

        // Dashboard banners (festivals, new features) are made on the
        // monitor site; institutes read them from here with monitor_key.
        'banners_url' => env('NEXORA_BANNERS_URL', 'https://edu.nexorait.lk'),

        // NexoraLMS (feature "lms"): the secret the LMS sends to read
        // /api/lms/teachers (empty = 404), and this institute's LMS site
        // for the admin menu link, e.g. https://savidya.nexoralms.com
        'lms_key' => env('NEXORA_LMS_KEY', ''),
        'lms_url' => env('NEXORA_LMS_URL', ''),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID'),
    ],

    // php artisan backup:files (photos and uploads to Cloudflare R2)
    'backup_files' => [
        // This institute's folder in the bucket, e.g. "savidya". Empty: the site's host name.
        'folder' => env('BACKUP_R2_FOLDER'),
        // Deleted or replaced files are kept this many days, then removed.
        'keep_days' => (int) env('BACKUP_R2_KEEP_DAYS', 14),
    ],

    'google_drive' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
        'folder_id' => env('GOOGLE_DRIVE_FOLDER_ID'),
    ],

    'bulk_delay' => env('SMS_BULK_DELAY', 500000),
];
