<?php
// Copia este archivo como config.php y ajusta las credenciales locales de MySQL.
return [
    'db_host' => '127.0.0.1',
    'db_name' => 'contrataciones_camins',
    'db_user' => 'root',
    'db_pass' => '',
    // En producción, define aquí un origen concreto, por ejemplo https://contrataciones.institucion.bo
    'allowed_origin' => 'http://localhost:4200',
    'upload_dir' => __DIR__ . '/../uploads',
    'max_upload_bytes' => 15 * 1024 * 1024,
];
