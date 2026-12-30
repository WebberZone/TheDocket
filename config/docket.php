<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Docket Application Settings
    |--------------------------------------------------------------------------
    |
    | App policy for the read-later pipeline. Most of this is policy rather
    | than per-deployment secrets, so it lives here (not .env). The values
    | that genuinely differ per host are pulled from DOCKET_* variables, and
    | the knobs listed in App\Services\Settings::fields() can also be
    | overridden at runtime from the Settings page.
    |
    */

    /*
    | Hosted mode, for a service that runs Docket for other people. It hides
    | everything that belongs to whoever runs the server (installer, updater,
    | mail, backup and server settings, maintenance tools, system status) and
    | turns on usage limits. Self-hosted installs leave it off.
    */
    'hosted' => (bool) env('DOCKET_HOSTED', false),

    'addons_disabled' => (bool) env('DOCKET_ADDONS_DISABLED', false),

    /*
    | What a hosted Docket offers, by App\Enums\Feature value: the operator's
    | switch, which a hosted add-on may set at runtime. A feature not listed
    | here, including a new one, is unavailable. Self-hosted ignores it.
    */
    'hosted_features' => ['reminders', 'listen'],

    /*
    | Features that start off. The rest are on until turned off.
    */
    'features' => ['digest' => false, 'assistants' => false],

    /*
    | The filesystem disk for article images. A library can point this at
    | another disk, such as an S3 prefix.
    */
    'media' => [
        'disk' => 'local',
    ],

    /*
    | Optional db:seed inputs for rebuilding an EMPTY database. The
    | installer writes none of them to .env and the running app never
    | reads them — the owner's identity lives only in the users table.
    | DatabaseSeeder refuses to run without DOCKET_USER_PASSWORD: there
    | is deliberately no default password.
    */
    'user' => [
        // ?: not the env() default param: a present-but-empty line in .env
        // (e.g. DOCKET_USER_NAME=) would otherwise seed an empty string.
        'name' => env('DOCKET_USER_NAME') ?: 'Docket Owner',
        'email' => env('DOCKET_USER_EMAIL') ?: 'owner@example.com',
        'password' => env('DOCKET_USER_PASSWORD') ?: null,
    ],

    /*
    | Installer state: the "installed" marker that keeps /install closed even
    | if the database is briefly unreadable, the one-time setup code the web
    | installer asks for, and the lock that serializes installations. Outside
    | public/, and readable only from the server.
    */
    'install' => [
        'state_path' => env('DOCKET_INSTALL_STATE_PATH') ?: storage_path('app/install'),
    ],

    /*
    | How queued work runs. With via_scheduler on (the default), the one
    | scheduler cron also runs queue:work --stop-when-empty every minute, so
    | a stock install needs nothing but that single cron line. Set
    | DOCKET_QUEUE_VIA_SCHEDULER=false when a dedicated queue:work service
    | (systemd/supervisor) runs instead.
    */
    'queue' => [
        'via_scheduler' => (bool) env('DOCKET_QUEUE_VIA_SCHEDULER', true),
    ],

    /*
    | The scheduler heartbeat: schedule:run touches this file every minute
    | and the dashboard warns when it goes stale. File-based deliberately —
    | clearing caches must not trigger a false alarm.
    */
    'scheduler' => [
        'heartbeat_path' => env('DOCKET_SCHEDULER_HEARTBEAT_PATH') ?: storage_path('app/scheduler-heartbeat'),
    ],

    /*
    | Fetching saved pages. Every request goes through App\Services\SafeHttpClient,
    | which refuses private, loopback and link-local addresses after DNS
    | resolution, follows redirects itself (re-checking each hop) and stops
    | reading once a body passes the size cap.
    */
    'feeds' => [
        // Subscriptions, new articles a day from all feeds together, and
        // articles saved by feeds the library may hold. 0 means no limit.
        'max' => 100,
        'items_per_day' => 25,
        'max_items' => 1000,
        // New entries saved from one feed at each check.
        'per_poll' => 20,
        'interval_minutes' => 60,
        // Largest feed read, in kilobytes (2 MB).
        'max_kb' => 2048,
    ],

    'rules' => [
        // Rules that may be kept. 0 means no limit.
        'max' => 100,
    ],

    'ai' => [
        // The model used when the owner names none. Blank means they must.
        'models' => [
            'anthropic' => 'claude-haiku-5-5',
            'openai' => 'gpt-6.3-astra',
            'openrouter' => '',
            'xai' => 'grok-4.7',
        ],
        // Characters of the article sent, and tokens the reply may use.
        'max_input_chars' => 40000,
        'max_output_tokens' => 4000,
        'timeout' => 60,
        'per_day' => 50,
    ],

    'link_check' => [
        'enabled' => false,
        // Links asked about each hour, and how long before a good one is asked again.
        'per_run' => 20,
        'interval_days' => 30,
        'timeout' => 15,
    ],

    'page_copy' => [
        'enabled' => false,
        // Copy every newly fetched page, not only the ones the owner asks for.
        'automatic' => true,
        // The whole file, and each stylesheet or image in it, in kilobytes.
        'max_kb' => 10240,
        'max_asset_kb' => 2048,
        'max_assets' => 60,
        // No more files are fetched after this long.
        'seconds' => 90,
    ],

    'pdf' => [
        // Largest PDF uploaded or fetched, in kilobytes (20 MB).
        'max_kb' => 20480,
        // Path to pdftotext; unset looks for it, blank turns it off.
        'pdftotext' => env('DOCKET_PDFTOTEXT'),
        // Use the PHP parser (needs the GD extension) when there is no pdftotext.
        'php_parser' => true,
        // Limits on reading one file's text, and the characters kept.
        'max_pages' => 1500,
        'timeout' => 30,
        'memory_limit' => '256M',
        'max_chars' => 1000000,
    ],

    'epub' => [
        // Images packed into one book, and the largest book emailed, in kilobytes (20 MB).
        'max_kb' => 20480,
    ],

    'fetch' => [
        'user_agent' => env(
            'DOCKET_USER_AGENT',
            'Mozilla/5.0 (compatible; Docket/1.0; +https://github.com/WebberZone/TheDocket)'
        ),
        // Seconds.
        'timeout' => 20,
        'connect_timeout' => 10,
        'max_redirects' => 5,
        // Largest HTML page read, in kilobytes (5 MB).
        'max_kb' => 5120,
        // Queued job retries; backoff is the seconds to wait between tries.
        'tries' => 3,
        'backoff' => [30, 300],
    ],

    /*
    | Inline and lead images are downloaded to private storage so saved
    | articles survive link rot. SVG is never stored locally: it can carry
    | scripts and the copies are served from this origin. Every limit below
    | is per article and counts attempts, not just successes, so a page full
    | of broken images can't keep a worker busy; images past a limit keep
    | their remote src.
    */
    'images' => [
        'enabled' => true,
        // The owner's own switch for pictures, under Settings → Reading.
        'save' => true,
        'convert_to_webp' => true,
        'webp_quality' => 80,
        // Per image, in kilobytes (5 MB).
        'max_kb' => 5120,
        // Download attempts per article, lead image included.
        'max_per_item' => 40,
        // Total downloaded per article, in kilobytes (25 MB).
        'max_total_kb' => 25600,
        // Seconds an article may spend downloading images, kept well inside
        // the fetch job's 300-second timeout.
        'time_budget' => 120,
    ],

    /*
    | Turned on in Settings (or by the web installer) when visitors reach
    | Docket through Cloudflare's proxy. See App\Http\Middleware\TrustCloudflare.
    */
    'network' => [
        'behind_cloudflare' => false,
    ],

    'assistants' => [
        // Whether connected AI assistants may save and organize; off until the owner turns it on.
        'write' => false,
    ],

    'screenshots' => [
        'enabled' => false,
        'cloudflare_account_id' => '',
        'cloudflare_api_token' => '',
        'timeout' => 40,
        'cooldown_minutes' => 5,
        // Seconds between queued captures. Cloudflare's free plan takes one every 10.
        'interval' => 10,
    ],

    /*
    |--------------------------------------------------------------------------
    | In-app updater
    |--------------------------------------------------------------------------
    |
    | Run an update as a detached background process, so the Tools screen can
    | show each step while it happens. Turn off on hosts that cannot start
    | background processes; the update then runs inside the request instead.
    |
    */

    /*
    | When off-site backups run, in APP_TIMEZONE: a day of the week (0 is Sunday)
    | or null for every day, and the hour. Set under Admin settings → Backups.
    */
    'backup' => ['day' => null, 'hour' => 2],

    /*
    | Full path to the PHP command-line binary, for the few jobs that start
    | a subprocess. Leave empty to detect it.
    */
    'php_binary' => env('DOCKET_PHP_BINARY'),

    'updates' => [
        'progress_file' => env('DOCKET_UPDATE_PROGRESS_FILE'),
        'auto_check' => (bool) env('DOCKET_UPDATE_CHECK', true),
    ],

    /*
    | Offline reading: the installed app keeps this many of the newest unread
    | articles, with their stored images, on the device, and refreshes them
    | whenever it is opened online. 0 turns it off and clears the copies.
    */
    'offline' => [
        'articles' => 30,
    ],

    /*
    | Reading time is word count divided by this, rounded up.
    */
    'words_per_minute' => 230,

    /*
    | Items per page on the lists.
    */
    'per_page' => 30,

    /*
    | The zone dates are shown in until one is chosen in Settings. Times are
    | stored in UTC.
    */
    'timezone' => env('APP_TIMEZONE', 'UTC'),

    /*
    | Pocket import: extraction jobs are spaced this many seconds apart so a
    | few thousand saved links don't hammer the sites (or the queue worker)
    | all at once.
    */
    // Largest message the email capture intake accepts.
    'email' => [
        'max_kb' => 2048,
    ],

    /*
    | Restoring an export zip: the largest links.json and settings.json in
    | it, what it may unpack to in all, and how far one file may expand.
    */
    'restore' => [
        'max_json_kb' => 2097152,
        'max_settings_kb' => 102400,
        'max_total_kb' => 52428800,
        'max_ratio' => 200,
    ],

    'import' => [
        'spacing_seconds' => 10,
        // Upload cap for the CSV or Pocket's ZIP, in kilobytes (20 MB).
        'max_kb' => 20480,
        // Upload cap for exports that carry article text, such as Docket's JSON.
        'max_large_kb' => 204800,
        // The most CSV a ZIP may unpack to, in kilobytes (500 MB).
        'max_unzipped_kb' => 512000,
    ],

];
