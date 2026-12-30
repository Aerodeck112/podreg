<?php

use App\Domain\Ops\PackageVerifier\PackageRules;

/*
 | Operare: instalare, actualizări semnate, backup, securitate, date personale.
 | Valorile sensibile vin din .env; restul sunt implicite sigure pentru cPanel (fără SSH, fără symlink, fără worker).
 */
return [
    // Director public separat (varianta public_html); completat de installer.
    'public_path' => env('PODREG_PUBLIC_PATH'),

    'install' => [
        // Fișierul creat PRIVAT de proprietar (File Manager) înainte de instalare; fără el installerul nu pornește.
        'secret_file' => storage_path('install.secret'),
        // Blocare persistentă după instalare. Trăiește în storage/ (neatins de pachetele de update).
        'lock_file' => storage_path('installed.lock'),
        // În producție aplicația refuză cererile web cât timp nu există lock-ul de instalare.
        'enforce' => (bool) env('OPS_ENFORCE_INSTALLED', env('APP_ENV', 'production') === 'production'),
    ],

    'update' => [
        'product' => 'podreg',
        // Cheia publică Ed25519 de încredere (base64, 32 octeți). Cheia privată rămâne în mediul de build.
        'public_key_file' => resource_path('keys/update-signing.pub'),
        'workdir' => storage_path('app/updates'),
        'max_zip_bytes' => (int) env('OPS_UPDATE_MAX_ZIP_MB', 200) * 1024 * 1024,
        'max_unpacked_bytes' => (int) env('OPS_UPDATE_MAX_UNPACKED_MB', 600) * 1024 * 1024,
        'max_files' => 60000,
        'max_ratio' => 200, // raport maxim dezarhivat/arhivat per fișier (anti zip-bomb)
        // Regulile de conținut (căi protejate, tipuri permise) sunt comune cu scriptul de build: PackageRules.
        'protected_paths' => PackageRules::PROTECTED_PATHS,
        'protected_exceptions' => PackageRules::PROTECTED_EXCEPTIONS,
        'allowed_extensions' => PackageRules::ALLOWED_EXTENSIONS,
        'allowed_basenames' => PackageRules::ALLOWED_BASENAMES,
        // Tabele care indică activitate comercială nouă: dacă au rânduri mai noi decât backupul, baza NU se restaurează automat.
        'business_tables' => ['payments', 'payment_proofs', 'orders', 'order_installments', 'contracts', 'study_fee_credits', 'leads'],
        'health_timeout' => 20,
        'keep_runs' => 5,
        // Injectare de defecte pentru testul de rollback (ignorată în producție).
        'simulate_failure' => env('OPS_UPDATE_SIMULATE_FAILURE'),
    ],

    'backup' => [
        'dir' => storage_path('app/backups'),
        'keep' => (int) env('OPS_BACKUP_KEEP', 14),
        'include_storage' => ['app/private', 'app/public'],
        'exclude_tables' => ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches'],
        'schedule_at' => env('OPS_BACKUP_AT', '02:40'),
    ],

    'cron' => [
        'heartbeat_key' => 'ops.cron.last_run',
        'stale_after_minutes' => 10,
        // Alternativă când găzduirea limitează cron-ul: GET /ops/web-cron/{token} (dezactivat implicit).
        'web_cron_enabled' => (bool) env('OPS_WEB_CRON_ENABLED', false),
        'web_cron_token' => env('OPS_WEB_CRON_TOKEN'),
    ],

    'health' => [
        'token' => env('OPS_HEALTH_TOKEN'),
        'min_free_disk_mb' => 200,
    ],

    'security' => [
        'mfa_required_roles' => ['superadmin', 'admin', 'finance'],
        'reauth_minutes' => (int) env('OPS_REAUTH_MINUTES', 10),
        'idle_timeout_minutes' => (int) env('OPS_IDLE_TIMEOUT_MINUTES', 30),
        'password_min_length' => 12,
        'login' => [
            'per_minute' => 5,
            // eșecuri consecutive => secunde de blocare (blocare progresivă pe e-mail + IP)
            'lockout_steps' => [5 => 60, 8 => 300, 12 => 1800, 16 => 7200],
            'decay_hours' => 24,
        ],
        'rate_limits' => [
            'public_forms_per_minute' => 6,
            'public_forms_per_hour' => 30,
            'api_quote_per_minute' => 30,
            'private_token_per_minute' => 20,
        ],
        'headers' => [
            'enabled' => (bool) env('OPS_SECURITY_HEADERS', true),
            'hsts_max_age' => 15552000,
            // Surse suplimentare (separate prin spațiu), ex. un CDN de hărți sau video aprobat.
            'csp_extra_script' => env('OPS_CSP_SCRIPT_SRC', ''),
            'csp_extra_frame' => env('OPS_CSP_FRAME_SRC', 'https://www.youtube-nocookie.com https://www.youtube.com https://www.google.com'),
            'csp_extra_connect' => env('OPS_CSP_CONNECT_SRC', ''),
            'csp_extra_img' => env('OPS_CSP_IMG_SRC', 'https://i.ytimg.com'),
        ],
    ],

    'privacy' => [
        // Job-ul de retenție rămâne OPRIT până la validarea juridică (docs/SECURITATE.md).
        'retention_enabled' => (bool) env('OPS_RETENTION_ENABLED', false),
        'defaults' => [
            'privacy.retention.lost_leads_months' => 24,
            'privacy.retention.inactive_leads_months' => 36,
            'privacy.retention.spam_days' => 30,
            'privacy.retention.payment_proofs_months' => 120,
            'privacy.retention.audit_months' => 24,
        ],
    ],
];
