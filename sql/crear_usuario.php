<?php
// Crea un usuario con contraseña al azar y la guarda FUERA del proyecto (sirve también en el servidor).
// Uso: php -c config\php-dev.ini sql\crear_usuario.php <usuario> "<Nombre>" <patio 1=León|2=Tijuana> <logistica|sysadmin> <archivo_claves>
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/inicio.php';

[, $usuario, $nombre, $patio, $rol, $archivo] = $argv + [null, '', '', '', '', ''];
$usuario = mb_strtolower(trim((string)$usuario));
if (!preg_match('/^[a-z0-9._-]{3,40}$/', $usuario) || trim((string)$nombre) === '' || !in_array((int)$patio, [1, 2], true)
    || !in_array($rol, ['logistica', 'sysadmin'], true) || $archivo === '') {
    exit("Uso: crear_usuario.php <usuario> \"<Nombre>\" <1|2> <logistica|sysadmin> <archivo_claves>\n");
}
if (str_starts_with(realpath(dirname($archivo)) ?: '', realpath(RAIZ))) {
    exit("El archivo de contraseñas debe quedar FUERA del proyecto.\n");
}
$st = db()->prepare('SELECT id FROM usuarios WHERE usuario = ?');
$st->execute([$usuario]);
if ($st->fetch()) {
    exit("El usuario $usuario ya existe (no se cambia su contraseña).\n");
}
$clave = substr(strtr(base64_encode(random_bytes(12)), '+/', 'xy'), 0, 14);
db()->prepare('INSERT INTO usuarios (usuario, nombre, contrasena, patio_id, rol) VALUES (?, ?, ?, ?, ?)')
    ->execute([$usuario, trim((string)$nombre), password_hash($clave, PASSWORD_BCRYPT), (int)$patio, $rol]);
file_put_contents($archivo, "$usuario=$clave\n", FILE_APPEND);
echo "Usuario $usuario creado ($rol). Contraseña guardada en $archivo\n";
