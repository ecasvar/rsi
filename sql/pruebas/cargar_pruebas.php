<?php
// Carga datos ficticios y crea los usuarios de prueba (Orlando - León, Araceli - Tijuana, sysadmin).
// Las contraseñas se generan al azar y se guardan FUERA del proyecto, en el archivo que se indica.
// Uso: php -c config\php-dev.ini sql\pruebas\cargar_pruebas.php D:\mariadb-sri\usuarios_prueba.txt
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../../app/inicio.php';

if (empty($CONFIG['modo_pruebas'])) {
    exit("Esto sólo se corre en modo pruebas.\n");
}
$archivoClaves = $argv[1] ?? '';
if ($archivoClaves === '' || str_starts_with(realpath(dirname($archivoClaves)) ?: '', realpath(RAIZ))) {
    exit("Indica un archivo FUERA del proyecto para guardar las contraseñas.\n");
}

$pdo = db();
$sql = file_get_contents(__DIR__ . '/datos_prueba.sql');
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (preg_split('/;\s*(\r?\n|$)/', $sql) as $s) {
    if (trim($s) !== '') {
        $pdo->exec($s);
    }
}
echo "Datos de prueba cargados.\n";

$usuarios = [
    ['orlando', 'Orlando', 1, 'logistica'],
    ['araceli', 'Araceli', 2, 'logistica'],
    ['sysadmin', 'sysadmin', 1, 'sysadmin'],
];
$lineas = [];
foreach ($usuarios as [$usuario, $nombre, $patio, $rol]) {
    $existe = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
    $existe->execute([$usuario]);
    if ($existe->fetch()) {
        echo "  usuario $usuario ya existía (no se cambia su contraseña)\n";
        continue;
    }
    $clave = substr(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), 0, 14);
    $pdo->prepare('INSERT INTO usuarios (usuario, nombre, contrasena, patio_id, rol) VALUES (?, ?, ?, ?, ?)')
        ->execute([$usuario, $nombre, password_hash($clave, PASSWORD_BCRYPT), $patio, $rol]);
    $lineas[] = "$usuario=$clave";
    echo "  usuario $usuario creado\n";
}
if ($lineas) {
    file_put_contents($archivoClaves, "; Usuarios de PRUEBA de SRI (localhost:8082)\n" . implode("\n", $lineas) . "\n", FILE_APPEND);
    echo "Contraseñas guardadas en $archivoClaves\n";
}
