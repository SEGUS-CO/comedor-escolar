<?php

return [
    'refused_env' => 'demo:setup solo corre con APP_ENV=local (actual: :env). No se cambió nada.',
    'refused_db' => 'demo:setup solo reconstruye una de [:allowed] mediante DATABASE_URL y DB_DATABASE (recibido: :db). No se cambió nada.',
    'reset' => 'Recreando el esquema de :db (como comedor_owner)...',
    'migrate' => 'Aplicando las migraciones de dbmate...',
    'seed' => 'Cargando los datos de la presentación...',
    'email' => 'Correo',
    'role' => 'Rol',
    'password' => 'Contraseña',
    'done' => 'Demo lista. Arráncala con scripts/demo.sh o php artisan serve.',
];
