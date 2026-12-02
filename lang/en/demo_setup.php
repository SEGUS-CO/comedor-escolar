<?php

return [
    'refused_env' => 'demo:setup only runs with APP_ENV=local (current: :env). Nothing was changed.',
    'refused_db' => 'demo:setup only rebuilds one of [:allowed] through DATABASE_URL and DB_DATABASE (got: :db). Nothing was changed.',
    'reset' => 'Recreating the schema of :db (as comedor_owner)...',
    'migrate' => 'Running the dbmate migrations...',
    'seed' => 'Loading the presentation data...',
    'email' => 'Email',
    'role' => 'Role',
    'password' => 'Password',
    'done' => 'Demo ready. Start it with scripts/demo.sh or php artisan serve.',
];
