<?php

return [

    /*
    | Where OHA forms, reports and ODPs are kept. A private disk: files are only
    | ever handed out by the download routes, never served directly.
    */
    'disk' => env('OHA_DISK', 'oha'),

    /* Largest OHA form accepted, in kilobytes. The 2026 form is about 250 KB. */
    'max_upload_kb' => (int) env('OHA_MAX_UPLOAD_KB', 20480),

    /* Largest profile photo accepted, in kilobytes (it is cropped and shrunk after). */
    'max_photo_kb' => (int) env('OHA_MAX_PHOTO_KB', 5120),

    /*
    | When something counts as "due soon", in days: an assessment deadline (Timelines'
    | gates view), and an ODP task (its "soon" state on Timelines and the dashboards).
    */
    'due_soon_days' => [
        'deadlines' => 7,
        'odp_tasks' => 30,
    ],

    /*
    | How long the sidebar's badges are kept before they are counted again, in seconds.
    | Any change recorded in the audit trail counts them again at once. 0: every page.
    */
    'badge_cache_seconds' => (int) env('OHA_BADGE_CACHE_SECONDS', 60),

    /*
    | The nightly backup on the server (decided 29 Nov 2026; an off-site copy comes later):
    | the database and the stored files, kept for keep_days in dir (outside the site's own
    | folder), each run's result in a small status file the Administrators' banner reads.
    | Off unless OHA_BACKUPS=true (the live site and the demo set it). pg_dump is PostgreSQL's
    | own dump tool: its full path where it is not on the PATH.
    */
    'backups' => [
        'enabled' => (bool) env('OHA_BACKUPS', false),
        'dir' => env('OHA_BACKUP_DIR', dirname(base_path()).DIRECTORY_SEPARATOR.'backups'),
        'name' => env('OHA_BACKUP_NAME', basename(base_path())),
        'keep_days' => (int) env('OHA_BACKUP_KEEP_DAYS', 7),
        // The folder of stored files to archive, inside the site's own folder.
        'files' => env('OHA_BACKUP_FILES', 'storage/app/private'),
        'pg_dump' => env('OHA_PG_DUMP', 'pg_dump'),
        // PostgreSQL's own client, used by the restore test (oha:restore-test).
        'psql' => env('OHA_PSQL', 'psql'),
    ],

    /*
    | Where AAYMCA is: a National General Secretary's or Board Chairperson's last day of
    | access ends at midnight here.
    */
    'timezone' => 'Africa/Nairobi',

    /*
    | Sign-in protection (decided 29 Nov 2026).
    |   idle_minutes    signed out after this long without activity, unless "Keep me signed
    |                   in" was ticked (then up to 14 days: auth.guards.web.remember). The
    |                   session itself lasts 5 minutes longer, so the page's timer acts first.
    |   warn_seconds    the warning shown before that sign-out
    |   lock_after      failed sign-ins within lock_window_minutes that lock the account…
    |   lock_minutes    …for this long (an Administrator can unlock it sooner)
    |   code_minutes    an emailed code (new computer or phone, forgotten password) works
    |                   this long, for code_attempts tries; a new one after resend_seconds
    */
    'sign_in' => [
        'idle_minutes' => (int) env('OHA_IDLE_MINUTES', 30),
        'warn_seconds' => 120,
        'lock_after' => 5,
        'lock_window_minutes' => 15,
        'lock_minutes' => 15,
        'code_minutes' => 10,
        'code_attempts' => 5,
        'resend_seconds' => 60,
    ],

    /*
    | Stage 2, ODP follow-up: how many follow-ups a cycle has, after the assessment is closed.
    | 3, as in the ODP template. Their dates are agreed with each movement, not fixed (decided
    | 12 Nov 2026).
    */
    'follow_ups' => (int) env('OHA_FOLLOW_UPS', 3),

    /*
    | The demo site (demo.oha.africaymca.org): the same platform, for trying it with made-up
    | data. On, it shows a "Demo" banner and offers one-click sign-in for each role;
    | oha:demo-reset starts it again by hand. Never on the live site.
    */
    'demo' => (bool) env('OHA_DEMO', false),

    /*
    | On the demo site, each visitor registers and gets a demo of their own (a
    | "sandbox"): their own tables, in their own PostgreSQL schema, and their own files.
    | What one visitor does, nobody else sees. A demo unused for sandbox_days is deleted,
    | with its visitor's account; at most sandbox_max exist (the least recently used goes).
    */
    'demo_sandboxes' => (bool) env('OHA_DEMO_SANDBOXES', true),
    // One shared demo: every visitor works in the showcase itself (no private copies), so
    // what anyone does, everyone sees. Off: each visitor works in a private copy.
    'demo_shared' => (bool) env('OHA_DEMO_SHARED', true),
    'demo_sandbox_days' => (int) env('OHA_DEMO_SANDBOX_DAYS', 30),
    'demo_sandbox_max' => (int) env('OHA_DEMO_SANDBOX_MAX', 200),
    // The showcase's files (null: the platform's usual folder, storage/app/private/oha).
    'demo_showcase_folder' => env('OHA_DEMO_SHOWCASE_FOLDER'),
    // The demo's movements go by "Sample YMCA 1" to "Sample YMCA 23", never their real
    // names (App\Demo\DemoMovements). Off only in the tests written with the real names.
    'demo_sample_names' => (bool) env('OHA_DEMO_SAMPLE_NAMES', true),

    /*
    | Whether the demo really sends email, through the site's mail settings: only the
    | visitor's own "choose a new password" link, marked "Demo" (the demo people are at
    | example.org and are never emailed). Off, mail is only written to the log.
    */
    'demo_mail' => (bool) env('OHA_DEMO_MAIL', false),

    /* How many rows a long list shows per page (assessments, users, audit, notifications). */
    'per_page' => (int) env('OHA_PER_PAGE', 25),

    /*
    | Google Drive, where staff write the ODP together. The platform reads each linked
    | ODP document as a Google service account: a JSON key from AAYMCA's Google Cloud
    | project, kept outside the public folder. Without a key, the ODP is uploaded by hand
    | only. The platform only reads: it never changes anything in Google Drive.
    |
    | quiet_minutes: a document still being typed in is left until nobody has changed it
    | for this long, so one sitting of edits becomes one version, not dozens.
    */
    'drive' => [
        'credentials' => env('GOOGLE_SERVICE_ACCOUNT_JSON'),
        // Optional: an africaymca.org account the service account acts as (domain-wide
        // delegation), for when Workspace does not allow sharing with outside addresses.
        'act_as' => env('GOOGLE_DRIVE_ACT_AS'),
        'quiet_minutes' => (int) env('OHA_DRIVE_QUIET_MINUTES', 10),
    ],

    /* The blank OHA form staff send to a movement. */
    'blank_form' => resource_path('templates/YMCA-OHA-Form-2026-v1.0-BLANK.xlsx'),

    /*
    | The official report template (Version 5, March 2026) and ODP template, corrected to
    | the form: the report's Financial Stability maximum is 20, not 21, so the scored
    | maxima total 84; the ODP's priorities are numbered 1.1 to 9.3.
    */
    'report_template' => resource_path('templates/YMCA-OHA-Report-Template-2026.docx'),
    'odp_template' => resource_path('templates/YMCA-ODP-Template-2026.xlsx'),

    /*
    | The real form, report and ODP of 11 National Movements, one folder each, loaded
    | locally by NationalMovementsSeeder. Real movement data, so kept outside version
    | control.
    */
    'national_movements' => env('OHA_NATIONAL_MOVEMENTS', base_path('../National Movements')),

    /*
    | The Zambia YMCA 2026 documents, used for local sample data and for tests
    | of the form reader. They hold a real movement's data, so they live outside
    | version control until AAYMCA decides otherwise.
    */
    'zambia' => [
        'form' => env('OHA_ZAMBIA_FORM', base_path('../Zambia Docs/ZAM26 YMCA Annual Organisational Health Assessment Form.xlsx')),
        'report' => env('OHA_ZAMBIA_REPORT', base_path('../Zambia Docs/OHA Analysis Report Zambia YMCA 2026.docx')),
        'odp' => env('OHA_ZAMBIA_ODP', base_path('../Zambia Docs/Organisational Development Plan-Zambia YMCA.xlsx')),
    ],

];
