<?php

return [

    'disk' => env('MEDIA_DISK', 'local'),

    'driver' => env('MEDIA_DRIVER', 'local'),

    'max_upload_bytes' => (int) env('MEDIA_MAX_UPLOAD_BYTES', 5_242_880),

    // HTTP loopback is allowed only for isolated local development.
    'allow_insecure_local_endpoint' => env('MEDIA_ALLOW_INSECURE_LOCAL_ENDPOINT', false),

];
