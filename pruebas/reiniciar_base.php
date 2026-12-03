<?php
// Borra y vuelve a crear la base de PRUEBAS con sus datos ficticios. Conserva las contraseñas de los usuarios.
// Necesita el archivo privado de credenciales (fuera del proyecto). Nunca en el servidor.
// Uso: D:\php85\php.exe -c config\php-dev.ini pruebas\reiniciar_base.php D:\mariadb-sri\credenciales.ini
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.\n"); }
$cred = parse_ini_file($argv[1] ?? '') ?: exit("Indica el archivo de credenciales.\n");
$c = $CONFIG['db'];
if ((int)$c['port'] !== 3309) { exit("La base de pruebas es la del puerto 3309.\n"); }

$hashes = db()->query('SELECT usuario, contrasena FROM usuarios')->fetchAll(PDO::FETCH_KEY_PAIR);
$root = new PDO("mysql:host={$c['host']};port={$c['port']};charset=utf8mb4", 'root', $cred['root_password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("DROP DATABASE IF EXISTS `{$c['name']}`");
$root->exec("CREATE DATABASE `{$c['name']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

$php = escapeshellarg(PHP_BINARY) . ' -c ' . escapeshellarg((string)php_ini_loaded_file());
echo shell_exec("$php " . escapeshellarg(__DIR__ . '/../sql/aplicar.php'));
$tmp = sys_get_temp_dir() . '/sri_claves_' . bin2hex(random_bytes(4)) . '.txt';
shell_exec("$php " . escapeshellarg(__DIR__ . '/../sql/pruebas/cargar_pruebas.php') . ' ' . escapeshellarg($tmp));
@unlink($tmp);   // usuarios nuevos sólo si no había; abajo se restauran las contraseñas de antes

$pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
foreach ($hashes as $usuario => $hash) {
    $pdo->prepare('UPDATE usuarios SET contrasena = ? WHERE usuario = ?')->execute([$hash, $usuario]);
}
echo "Base de pruebas reiniciada; contraseñas de " . count($hashes) . " usuario(s) conservadas.\n";
