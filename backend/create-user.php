<?php
// Uso desde una terminal: php create-user.php usuario "Nombre" rol area
// Ejemplo: php create-user.php solicitante "María Quispe" solicitante unidad-solicitante
declare(strict_types=1);
$configPath = __DIR__ . '/config/config.php';
if (!is_file($configPath)) { fwrite(STDERR, "Falta config/config.php; copia config.example.php y configura MySQL.\n"); exit(1); }
if ($argc !== 5) { fwrite(STDERR, "Uso: php create-user.php usuario \"Nombre\" rol area\n"); exit(1); }
[$script, $username, $name, $role, $area] = $argv;
$roles = ['solicitante','jefe-medico','adm-financiero','presupuesto','planificacion','contrataciones','superadmin'];
if (!in_array($role, $roles, true)) { fwrite(STDERR, "Rol no válido.\n"); exit(1); }
$password = bin2hex(random_bytes(24));
$config = require $configPath;
$pdo = new PDO("mysql:host={$config['db_host']};dbname={$config['db_name']};charset=utf8mb4", $config['db_user'], $config['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$stmt = $pdo->prepare('INSERT INTO usuarios (username,name,password_hash,role,area) VALUES (?,?,?,?,?)');
$stmt->execute([$username, $name, password_hash($password, PASSWORD_DEFAULT), $role, $area]);
fwrite(STDOUT, "Perfil creado. El acceso se elige en la pantalla inicial.\n");
