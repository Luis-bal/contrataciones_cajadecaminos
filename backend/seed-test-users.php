<?php
/**
 * Crea perfiles de prueba para Contrataciones Camins.
 * Uso: php seed-test-users.php
 * Requiere backend/config/config.php y la tabla usuarios instalada.
 * Los usuarios existentes nunca se modifican.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    fwrite(STDERR, "Este script solo se puede ejecutar desde la consola.\n");
    exit(1);
}

$configPath = __DIR__ . '/config/config.php';
if (!is_file($configPath)) {
    fwrite(STDERR, "Falta backend/config/config.php. Configura MySQL antes de continuar.\n");
    exit(1);
}

$users = [
    ['solicitante',    'María Quispe (Prueba)',       'solicitante',    'unidad-solicitante', 'Área Médica'],
    ['jefemedico',     'Carlos Rojas (Prueba)',       'jefe-medico',    'jefe-medico',        'Jefatura Médica'],
    ['financiero',     'Ana Flores (Prueba)',         'adm-financiero', 'adm-financiero',     'Administración Financiera'],
    ['presupuesto',    'Luis Vargas (Prueba)',        'presupuesto',    'presupuesto',        'Presupuesto'],
    ['planificacion',  'Rosa Mendoza (Prueba)',       'planificacion',  'planificacion',      'Planificación'],
    ['contrataciones', 'Javier Salas (Prueba)',       'contrataciones', 'contrataciones',     'Unidad de Contrataciones'],
    ['admin',          'Super Administrador (Prueba)','superadmin',     'global',             'Administración'],
];

try {
    $config = require $configPath;
    $pdo = new PDO(
        "mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4",
        $config['db_user'],
        $config['db_pass'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );

    $find = $pdo->prepare('SELECT id FROM usuarios WHERE username = ? LIMIT 1');
    $insert = $pdo->prepare(
        'INSERT INTO usuarios (username, name, password_hash, role, area, department, active) VALUES (?, ?, ?, ?, ?, ?, 1)'
    );

    $created = 0;
    $existing = 0;
    foreach ($users as [$username, $name, $role, $area, $department]) {
        $find->execute([$username]);
        if ($find->fetch()) {
            fwrite(STDOUT, "Se conserva: {$username} (ya existe)\n");
            $existing++;
            continue;
        }

        // La aplicación usa selección de perfil; el hash aleatorio cumple el esquema sin crear una clave compartida.
        $unusedPassword = bin2hex(random_bytes(32));
        $insert->execute([$username, $name, password_hash($unusedPassword, PASSWORD_DEFAULT), $role, $area, $department]);
        fwrite(STDOUT, "Creado: {$username} — {$role}\n");
        $created++;
    }

    fwrite(STDOUT, "\nListo. Perfiles creados: {$created}; ya existentes: {$existing}.\n");
    fwrite(STDOUT, "Abre la aplicación y selecciona el perfil en la pantalla inicial.\n");
} catch (Throwable $error) {
    fwrite(STDERR, "No se pudieron crear los perfiles: {$error->getMessage()}\n");
    exit(1);
}
