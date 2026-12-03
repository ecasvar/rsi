<?php
// Corre todas las pruebas en orden. SÓLO en la base de pruebas: mueven y borran datos de prueba.
// Primero reinicia la base de pruebas.
// Uso: D:\php85\php.exe -c config\php-dev.ini pruebas\correr_todas.php D:\mariadb-sri\credenciales.ini
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit; }
$php = PHP_BINARY;
$ini = php_ini_loaded_file();
$total = 0;
echo shell_exec(escapeshellarg($php) . ($ini ? ' -c ' . escapeshellarg($ini) : '') . ' ' . escapeshellarg(__DIR__ . '/reiniciar_base.php') . ' ' . escapeshellarg($argv[1] ?? ''));
foreach (glob(__DIR__ . '/0*.php') as $f) {
    echo '== ' . basename($f) . "\n";
    $salida = shell_exec(escapeshellarg($php) . ($ini ? ' -c ' . escapeshellarg($ini) : '') . ' ' . escapeshellarg($f) . ' 2>&1');
    foreach (explode("\n", (string)$salida) as $l) {
        if (str_starts_with($l, '  MAL') || str_starts_with($l, 'Resultado') || str_contains($l, 'error')) {
            echo $l . "\n";
        }
    }
    if (!preg_match('/Resultado: \d+ bien, 0 mal/', (string)$salida)) {
        $total++;
    }
}
echo $total ? "\nHAY $total ARCHIVO(S) CON FALLAS\n" : "\nTodo bien.\n";
