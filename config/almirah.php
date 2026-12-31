<?php

return [
    // Where file contents live: "local" (this server) or "s3" (Amazon S3, Cloudflare R2, MinIO).
    'disk' => env('ALMIRAH_DISK', 'local'),

    // New people get this much room, in gigabytes. Empty means no limit.
    'default_quota_gb' => env('ALMIRAH_DEFAULT_QUOTA_GB', 15),

    'trash_days' => (int) env('ALMIRAH_TRASH_DAYS', 30),

    // Older versions are thinned out after so many days or versions, unless somebody keeps them.
    'version_days' => (int) env('ALMIRAH_VERSION_DAYS', 30),
    'version_count' => (int) env('ALMIRAH_VERSION_COUNT', 100),

    'max_file_bytes' => (int) env('ALMIRAH_MAX_FILE_GB', 50) * 1024 ** 3,

    // Programs that are used if they are installed. Without them there is only no picture for PDFs and videos.
    'pdftoppm' => env('ALMIRAH_PDFTOPPM', 'pdftoppm'),
    'pdftotext' => env('ALMIRAH_PDFTOTEXT', 'pdftotext'),
    'ffmpeg' => env('ALMIRAH_FFMPEG', 'ffmpeg'),

    // Shows the demo accounts on the sign-in page.
    'demo' => (bool) env('ALMIRAH_DEMO', false),
];
