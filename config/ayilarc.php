<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Organisation
    |--------------------------------------------------------------------------
    | Shown throughout the UI and in notification emails. Set
    | AYILARC_PORTAL_URL to the address users use to reach AyilArc.
    */

    'organisation' => env('AYILARC_ORG_NAME', 'AyilArc'),
    'client_code_prefix' => env('AYILARC_CODE_PREFIX', 'AH-'),
    'portal_url' => env('AYILARC_PORTAL_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Diagram uploads
    |--------------------------------------------------------------------------
    | Diagrams are client architecture documents, so they live on a private
    | disk and are streamed through an authenticated route — never linked
    | directly from public/.
    */

    'uploads' => [
        'disk' => env('AYILARC_DIAGRAM_DISK', 'local'),
        'max_size_kb' => (int) env('AYILARC_MAX_UPLOAD_KB', 25600),
        'allowed_extensions' => ['png', 'jpg', 'jpeg', 'svg', 'pdf', 'drawio', 'vsdx'],
        'keep_versions' => (bool) env('AYILARC_KEEP_VERSIONS', true),
        'require_approval' => (bool) env('AYILARC_REQUIRE_APPROVAL', false),
        'recycle_bin_days' => (int) env('AYILARC_RECYCLE_DAYS', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Backup and recovery
    |--------------------------------------------------------------------------
    | Archives contain every client's architecture, so they live on a private
    | disk and are only reachable through an authorised, streamed download.
    |
    | signing_key authenticates archives this installation produced. Restores
    | reject anything without a valid HMAC, because a checksum only proves an
    | archive is intact — not that we created it. Keep this key OUT of the
    | backups themselves and store a copy with your disaster-recovery runbook.
    */

    'backup' => [
        'disk' => env('AYILARC_BACKUP_DISK', 'backups'),
        'signing_key' => env('AYILARC_BACKUP_KEY', env('APP_KEY')),

        // Archives this code can restore. Bump when the format changes.
        'format_version' => 1,

        // Seconds. pg_dump on a large database can be slow.
        'timeout' => (int) env('AYILARC_BACKUP_TIMEOUT', 1800),

        'retention' => [
            'daily' => (int) env('AYILARC_RETAIN_DAILY', 7),
            'weekly' => (int) env('AYILARC_RETAIN_WEEKLY', 4),
            // Backups that have never been verified are never auto-deleted
            // if doing so would leave no verified archive at all.
            'keep_last_verified' => true,
        ],

        // Optional second destination, e.g. a mounted NAS or an S3/MinIO disk.
        'offsite_disk' => env('AYILARC_OFFSITE_DISK'),

        // Scratch resources used by backup:verify-restore.
        'verify' => [
            'database_prefix' => env('AYILARC_VERIFY_DB_PREFIX', 'ayilarc_verify_'),
            'enabled' => (bool) env('AYILARC_VERIFY_ENABLED', true),
        ],
    ],

];
