<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Local Backup Storage
    |--------------------------------------------------------------------------
    |
    | Relative directory under storage/app/private where .rsc backups are stored.
    | Structure: {local_root}/YYYY-MM/{AREA_CODE}_YYYY-MM-DD.rsc
    |
    */
    'local_root' => env('POP_BACKUP_LOCAL_ROOT', 'backups'),

    /*
    |--------------------------------------------------------------------------
    | Mirror Folder (Google Drive for Desktop / OneDrive / Custom Local Drive)
    |--------------------------------------------------------------------------
    |
    | Optional absolute path (e.g. "G:\My Drive\Backup-MikroTik") where backups
    | are automatically mirrored in YYYY-MM/KODE_YYYY-MM-DD.rsc structure.
    |
    */
    'mirror_path' => env('POP_BACKUP_MIRROR_PATH'),
    'mirror_settings_path' => storage_path('app/private/backup-mirror.json'),

    /*
    |--------------------------------------------------------------------------
    | SSH Timeout & Command
    |--------------------------------------------------------------------------
    */
    'ssh_timeout' => (int) env('POP_BACKUP_SSH_TIMEOUT', 60),
    'export_command' => env('POP_BACKUP_EXPORT_COMMAND', '/export show-sensitive'),

    /*
    |--------------------------------------------------------------------------
    | Scheduled Backup Time (WIB / Asia/Jakarta)
    |--------------------------------------------------------------------------
    */
    'schedule_time' => env('POP_BACKUP_SCHEDULE_TIME', '02:00'),

    /*
    |--------------------------------------------------------------------------
    | Google Drive OAuth 2.0 Configuration
    |--------------------------------------------------------------------------
    */
    'google_drive' => [
        'client_id' => env('GOOGLE_DRIVE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_DRIVE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_DRIVE_REDIRECT_URI'),
        'refresh_token' => env('GOOGLE_DRIVE_REFRESH_TOKEN'),
        'root_folder' => env('GOOGLE_DRIVE_ROOT_FOLDER', 'Backup-MikroTik'),
        'token_storage_path' => storage_path('app/private/gdrive-oauth-token.enc'),
    ],
];
