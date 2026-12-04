<?php
// Arranque común: configuración, zona horaria, errores, base de datos, sesión, CSRF y acceso.
declare(strict_types=1);

const RAIZ = __DIR__ . '/..';
const MINUTOS_INACTIVIDAD = 240;   // 4 horas sin movimiento cierran la sesión
const MAX_INTENTOS_USUARIO = 5;    // intentos fallidos por usuario...
const MAX_INTENTOS_IP = 20;        // ...o por IP
const MINUTOS_BLOQUEO = 15;        // ...dentro de esta ventana

$archivoConfig = RAIZ . '/config/config.local.php';
if (!is_file($archivoConfig)) {
    http_response_code(500);
    exit('Falta config/config.local.php (copiar de config.ejemplo.php).');
}
$CONFIG = require $archivoConfig;

date_default_timezone_set($CONFIG['zona_horaria']);

ini_set('display_errors', $CONFIG['modo_pruebas'] ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', RAIZ . '/var/log/php-errores.log');
error_reporting(E_ALL);

// ---------------------------------------------------------------- Base de datos

function db(): PDO
{
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $c = $CONFIG['db'];
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        $pdo = new PDO($dsn, $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Hora de México (sin horario de verano desde 2022).
        $pdo->exec("SET time_zone = '-06:00'");
    }
    return $pdo;
}

/** Escapa texto para mostrarlo en HTML. */
function e(mixed $texto): string
{
    return htmlspecialchars((string)($texto ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

// ---------------------------------------------------------------- Sesión

function iniciar_sesion(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_name('SRI_SESION');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_start();

    // Cierre por inactividad.
    $ahora = time();
    if (isset($_SESSION['ultimo_movimiento']) && $ahora - $_SESSION['ultimo_movimiento'] > MINUTOS_INACTIVIDAD * 60) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['aviso'] = 'Tu sesión se cerró por inactividad. Vuelve a entrar.';
    }
    $_SESSION['ultimo_movimiento'] = $ahora;
}

// Encabezados de seguridad básicos para todas las páginas.
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    iniciar_sesion();
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_campo(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Detiene la petición si un POST no trae el código CSRF correcto. */
function csrf_verificar(): void
{
    $enviado = $_POST['csrf'] ?? '';
    if (!is_string($enviado) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
        http_response_code(400);
        exit('La página expiró o el formulario no es válido. Regresa, recarga e intenta de nuevo.');
    }
}

// ---------------------------------------------------------------- Acceso

/** Usuario que inició sesión (o null). Se vuelve a leer de la base para detectar usuarios desactivados. */
function usuario_actual(): ?array
{
    static $u = false;
    if ($u !== false) {
        return $u;
    }
    $u = null;
    if (!empty($_SESSION['usuario_id'])) {
        $st = db()->prepare(
            'SELECT u.id, u.usuario, u.nombre, u.patio_id, u.rol, p.nombre AS patio
               FROM usuarios u JOIN patios p ON p.id = u.patio_id
              WHERE u.id = ? AND u.activo = 1'
        );
        $st->execute([$_SESSION['usuario_id']]);
        $u = $st->fetch() ?: null;
        // El sysadmin trabaja "como" el patio que escoja arriba (León o Tijuana).
        if ($u !== null && $u['rol'] === 'sysadmin' && !empty($_SESSION['patio_trabajo'])) {
            $st = db()->prepare('SELECT id, nombre FROM patios WHERE id = ?');
            $st->execute([(int)$_SESSION['patio_trabajo']]);
            if ($p = $st->fetch()) {
                $u['patio_id'] = (int)$p['id'];
                $u['patio'] = $p['nombre'];
            }
        }
        if ($u === null) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
    }
    return $u;
}

function es_sysadmin(?array $u): bool
{
    return $u !== null && ($u['rol'] ?? '') === 'sysadmin';
}

/** Exige sesión iniciada; si no, manda a la pantalla de entrada. */
function requerir_login(): array
{
    $u = usuario_actual();
    if ($u === null) {
        redirigir('/login.php');
    }
    return $u;
}

/** Revisa usuario y contraseña con límite de intentos. Devuelve [ok, mensaje]. */
function intentar_login(string $usuario, string $contrasena, string $ip): array
{
    $pdo = db();
    $usuario = mb_strtolower(trim($usuario));

    $st = $pdo->prepare(
        'SELECT
            SUM(usuario = ? AND exito = 0) AS por_usuario,
            SUM(ip = ? AND exito = 0)      AS por_ip
           FROM intentos_login
          WHERE fecha > NOW() - INTERVAL ? MINUTE'
    );
    $st->execute([$usuario, $ip, MINUTOS_BLOQUEO]);
    $f = $st->fetch();
    if ((int)$f['por_usuario'] >= MAX_INTENTOS_USUARIO || (int)$f['por_ip'] >= MAX_INTENTOS_IP) {
        return [false, 'Demasiados intentos fallidos. Espera ' . MINUTOS_BLOQUEO . ' minutos e intenta de nuevo.'];
    }

    $st = $pdo->prepare('SELECT id, contrasena FROM usuarios WHERE usuario = ? AND activo = 1');
    $st->execute([$usuario]);
    $fila = $st->fetch();

    // Se verifica siempre una contraseña (aunque el usuario no exista) para no delatar qué usuarios existen.
    $hash = $fila['contrasena'] ?? password_hash(bin2hex(random_bytes(8)), PASSWORD_BCRYPT);
    $ok = password_verify($contrasena, $hash) && $fila !== false;

    $pdo->prepare('INSERT INTO intentos_login (usuario, ip, exito) VALUES (?, ?, ?)')
        ->execute([$usuario, $ip, $ok ? 1 : 0]);

    if (!$ok) {
        return [false, 'Usuario o contraseña incorrectos.'];
    }

    if (password_needs_rehash($fila['contrasena'], PASSWORD_BCRYPT)) {
        $pdo->prepare('UPDATE usuarios SET contrasena = ? WHERE id = ?')
            ->execute([password_hash($contrasena, PASSWORD_BCRYPT), $fila['id']]);
    }
    $pdo->prepare('UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?')->execute([$fila['id']]);

    session_regenerate_id(true);
    $_SESSION['usuario_id'] = (int)$fila['id'];
    unset($_SESSION['csrf']);
    return [true, ''];
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// ---------------------------------------------------------------- Avisos de una sola vez

function aviso(string $texto, string $tipo = 'success'): void
{
    $_SESSION['aviso_flash'] = ['texto' => $texto, 'tipo' => $tipo];
}

function tomar_aviso(): ?array
{
    $a = $_SESSION['aviso_flash'] ?? null;
    unset($_SESSION['aviso_flash']);
    return $a;
}
