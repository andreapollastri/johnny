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

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'garage' => [
        'key' => env('GARAGE_ACCESS_KEY_ID'),
        'secret' => env('GARAGE_SECRET_ACCESS_KEY'),
        'region' => env('GARAGE_DEFAULT_REGION', 'johnny'),
        'endpoint' => env('GARAGE_ENDPOINT'),
        'key_name' => env('GARAGE_KEY_NAME', 'johnny-default'),
        // Filesystem holding Garage data blocks; used for the dashboard disk gauge.
        'data_dir' => env('GARAGE_DATA_DIR', '/var/lib/johnny/data'),
        // S3 URL rclone uses for imports and exports run on this server (e.g. http://127.0.0.1:3900,
        // which skips Caddy and TLS). Empty: the public GARAGE_ENDPOINT.
        'internal_endpoint' => env('GARAGE_INTERNAL_ENDPOINT'),
        // Garage's Prometheus metrics (admin API, metrics_token of /etc/johnny/garage.toml): the
        // count of delete and write calls, for the alerts on unusual activity. Written by migration 013.
        'metrics_url' => env('GARAGE_METRICS_URL', 'http://127.0.0.1:3903/metrics'),
        'metrics_token' => env('GARAGE_METRICS_TOKEN'),
    ],

    'johnny' => [
        // The panel shells out to the johnny CLI (Garage passthrough) as the "johnny" system user.
        // Leave JOHNNY_CLI_SUDO_USER empty to call the binary directly (local demo, containers).
        'binary' => env('JOHNNY_CLI_BINARY', '/usr/local/bin/johnny'),
        // The JSON access log of the S3 site in Caddy: the calls in the usage charts of each bucket.
        'metrics' => [
            'access_log' => env('JOHNNY_S3_ACCESS_LOG', '/var/log/caddy/johnny-s3-access.log'),
        ],
        // How the last nightly backup went (scripts/johnny-nightly-backup.py): for notifications.
        'backup_state' => env('JOHNNY_BACKUP_STATE', '/var/lib/johnny-backup/state.json'),
        'sudo_user' => env('JOHNNY_CLI_SUDO_USER', 'johnny'),

        // Updates: the root updater (scripts/johnny-update) keeps its state in a JSON file the panel
        // reads; checking, starting and switching go through `sudo -n johnny update …` as root
        // (the exact command lines in /etc/sudoers.d/johnny-panel).
        'updates' => [
            'state' => env('JOHNNY_UPDATE_STATE', '/var/lib/johnny-update/state.json'),
            'sudo' => (bool) env('JOHNNY_UPDATE_SUDO', true),
            'version_file' => env('JOHNNY_VERSION_FILE', base_path('../VERSION')),
            'repository' => env('JOHNNY_REPOSITORY_URL', 'https://github.com/andreapollastri/johnny'),
        ],

        // Domains (Settings → Domains): the root tool (scripts/johnny-domains) moves the S3 API and the
        // panel to another domain and keeps its state in a JSON file the panel reads; the status and the
        // start of a change go through `sudo -n johnny domains status|start` as root (the exact command
        // lines in /etc/sudoers.d/johnny-panel; the new domains are written on standard input).
        'domains' => [
            'state' => env('JOHNNY_DOMAINS_STATE', '/var/lib/johnny-domains/state.json'),
            'sudo' => (bool) env('JOHNNY_DOMAINS_SUDO', true),
        ],

        // Long work on buckets, on the `operations` queue: emptying a bucket, deleting folders, making
        // and extracting ZIPs. Supervisor keeps its workers running (scripts/lib/johnny-worker.sh);
        // without them the scheduler does the work, one operation at a time.
        'operations' => [
            'connection' => env('JOHNNY_OPERATIONS_CONNECTION', 'operations'),
            // How long a finished ZIP waits to be downloaded.
            'zip_keep_hours' => (int) env('JOHNNY_ZIP_KEEP_HOURS', 24),
            // What an uploaded ZIP may hold.
            'zip_max_entries' => (int) env('JOHNNY_ZIP_MAX_ENTRIES', 100000),
            'zip_max_bytes' => (int) env('JOHNNY_ZIP_MAX_GB', 50) * 1024 ** 3,
            // Disk space the ZIPs always leave free: Garage writes on the same disk.
            'disk_reserve' => (int) env('JOHNNY_ZIP_DISK_RESERVE_GB', 2) * 1024 ** 3,
        ],

        // Imports and exports: each transfer is one rclone process, started by `artisan johnny:transfer`
        // as a detached process of the PHP-FPM user, not by the queue workers.
        'transfers' => [
            'rclone' => env('JOHNNY_RCLONE_BINARY', 'rclone'),
            // PHP CLI binary that runs artisan; empty: found next to the running PHP.
            'php' => env('JOHNNY_PHP_BINARY'),
            // Transfers running at the same time; the others wait their turn.
            'concurrency' => (int) env('JOHNNY_TRANSFER_CONCURRENCY', 2),
        ],
    ],

];
