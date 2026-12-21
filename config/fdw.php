<?php

return [

    'allow_in_production' => env('FDW_ALLOW_IN_PRODUCTION', false),

    'auth' => [
        'module'   => 'auth',
        'host'     => env('FDW_AUTH_HOST', '127.0.0.1'),
        'port'     => env('FDW_AUTH_PORT', '5432'),
        'database' => env('APP_ENV') === 'testing'
            ? env('FDW_AUTH_TEST_DB', 'test.ses.auth')
            : env('FDW_AUTH_DATABASE', 'ses.auth'),
        'user'     => env('FDW_AUTH_USERNAME', 'postgres'),
        'password' => env('FDW_AUTH_PASSWORD', 'postgres'),
    ],

];
