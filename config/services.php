<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    */

    'export' => [
        'webhook_url' => env('EXPORT_WEBHOOK_URL', 'https://httpbin.org/post'),
    ],

];
