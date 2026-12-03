<?php
// Aplica los scripts sql/NNN_*.sql que falten, en orden, y los anota en version_esquema.
// Uso: php -c config\php-dev.ini sql\aplicar.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../app/inicio.php';

$pdo = db();

/** Separa un script en sentencias (por ';' al final de línea; sin procedimientos). */
function sentencias(string $sql): array
{
    $sinComentarios = preg_replace('/^\s*--.*$/m', '', $sql);
    $partes = preg_split('/;\s*(\r?\n|$)/', $sinComentarios);
    return array_values(array_filter(array_map('trim', $partes), fn($s) => $s !== ''));
}

$archivos = glob(__DIR__ . '/[0-9][0-9][0-9]_*.sql');
sort($archivos);

// 001 crea la tabla de versiones; siempre se puede correr (es idempotente).
foreach (sentencias(file_get_contents($archivos[0])) as $s) {
    $pdo->exec($s);
}

$aplicadas = $pdo->query('SELECT version FROM version_esquema')->fetchAll(PDO::FETCH_COLUMN);
$aplicadas = array_map('intval', $aplicadas);
$anotar = $pdo->prepare('INSERT INTO version_esquema (version, nombre) VALUES (?, ?)');

$nuevos = 0;
foreach ($archivos as $archivo) {
    $nombre = basename($archivo);
    $version = (int)substr($nombre, 0, 3);
    if (in_array($version, $aplicadas, true)) {
        echo "  ya estaba: $nombre\n";
        continue;
    }
    // Los scripts son idempotentes (IF NOT EXISTS / INSERT IGNORE): si algo falla a medias, se puede volver a correr.
    foreach (sentencias(file_get_contents($archivo)) as $s) {
        $pdo->exec($s);
    }
    $anotar->execute([$version, $nombre]);
    echo "  aplicado:  $nombre\n";
    $nuevos++;
}
echo $nuevos === 0 ? "La base ya estaba al día.\n" : "Listo: $nuevos script(s) aplicado(s).\n";
