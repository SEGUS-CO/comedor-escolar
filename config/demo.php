<?php

// Presentation demo (php artisan demo:setup). Never used in production: the command refuses to run
// unless APP_ENV=local and the database is one of `databases`.
return [
    'databases' => ['comedor_dev'],
    'seed' => 'db/seeds/presentation.sql',
    'password' => 'demo1234',
    'users' => [
        'admin@demo.test' => 'school_admin',
        'tesoreria@demo.test' => 'treasurer',
        'cajero@demo.test' => 'cashier',
        'acudiente@demo.test' => 'guardian',
    ],
    'dbmate' => env('DBMATE_BIN', 'dbmate'),
];
