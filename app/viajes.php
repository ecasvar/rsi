<?php
// Viajes: captura, asignación, corrección, reprogramar, cancelar y mensaje para el operador.
declare(strict_types=1);

require_once __DIR__ . '/catalogos.php';
require_once __DIR__ . '/fila.php';

const TEMP_MIN = -40;
const TEMP_MAX = 90;

// ------------------------------------------------------------------ Consulta

const SQL_VIAJE = "
    SELECT v.*, c.nombre AS cliente, ls.nombre AS lugar_salida, lr.nombre AS lugar_reporte, lr.patio_id AS patio_reporte_id,
           o.nombre AS operador, o.celular AS operador_celular, t.numero AS tracto, k.numero AS caja, k.tamano AS caja_tamano,
           us.nombre AS capturo, p.nombre AS patio
      FROM viajes v
      LEFT JOIN clientes c ON c.id = v.cliente_id
      JOIN lugares ls  ON ls.id = v.lugar_salida_id
      JOIN lugares lr  ON lr.id = v.lugar_reporte_id
      JOIN patios p    ON p.id = v.patio_id
      JOIN usuarios us ON us.id = v.creado_por
      LEFT JOIN operadores o ON o.id = v.operador_id
      LEFT JOIN tractos t    ON t.id = v.tracto_id
      LEFT JOIN cajas k      ON k.id = v.caja_id";

function viaje_leer(int $id): ?array
{
    $st = db()->prepare(SQL_VIAJE . ' WHERE v.id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Estado que se ve en pantalla, calculado con la hora (nadie confirma nada). */
function viaje_estado(array $v): string
{
    if ($v['estado'] !== 'activo') {
        return $v['estado'];                 // liberado | cancelado
    }
    return strtotime($v['fecha_carga']) > time() ? 'por_cargar' : 'en_viaje';
}

const ESTADOS_VIAJE = [
    'por_cargar' => ['Por cargar', 'e-porcargar'],
    'en_viaje'   => ['Cargando / en viaje', 'e-enviaje'],
    'liberado'   => ['Liberado', 'e-disponible'],
    'cancelado'  => ['Cancelado', 'e-cancelado'],
];

function viaje_folio(array $v): string
{
    return 'V-' . str_pad((string)$v['id'], 5, '0', STR_PAD_LEFT);
}

function viaje_temp_texto(array $v): string
{
    if (!empty($v['vacio'])) {
        return 'VACÍO';
    }
    return $v['seco'] ? 'SECO' : $v['temperatura'] . ' °F';
}

/** ¿Ya pasó la llegada estimada y sigue sin liberar? (recordatorio de revisar GPS) */
function viaje_atrasado(array $v): bool
{
    return $v['estado'] === 'activo' && $v['llegada_estimada'] && strtotime($v['llegada_estimada']) < time();
}

/** Viajes activos de un patio. */
function viajes_activos_patio(int $patioId): array
{
    $st = db()->prepare(SQL_VIAJE . " WHERE v.estado = 'activo' AND v.patio_id = ? ORDER BY v.fecha_carga, v.id");
    $st->execute([$patioId]);
    return $st->fetchAll();
}

/** Viajes activos de OTRO patio que se reportan en lugares de este patio (lo que "va a llegar"). */
function viajes_por_llegar(int $patioId): array
{
    $st = db()->prepare(SQL_VIAJE . " WHERE v.estado = 'activo' AND lr.patio_id = ? AND v.patio_id <> ? ORDER BY COALESCE(v.llegada_estimada, v.fecha_carga), v.id");
    $st->execute([$patioId, $patioId]);
    return $st->fetchAll();
}

// ------------------------------------------------------------------ Equipo disponible

/**
 * Tractos o cajas que se pueden usar: activos, en el lugar de salida y sin viaje activo
 * (se permite el que ya trae el viaje $viajeId, para la edición).
 */
const LUGAR_TIJUANA = 3;
const PATIO_LEON = 1;
const PATIO_TIJUANA = 2;

/**
 * Tractos o cajas libres: activos, sin viaje activo, fuera de taller y que no estén NO APTOS por una falla.
 * $lugarId null = de cualquier lugar (para cambios a medio viaje).
 * Las cajas "en USA" sólo se ofrecen para viajes que salen de Tijuana (regresan cargadas).
 */
function equipo_disponible(string $tipo, ?int $lugarId, ?int $viajeId = null): array
{
    [$tabla, $col] = $tipo === 'tracto' ? ['tractos', 'tracto_activo'] : ['cajas', 'caja_activa'];
    $extra = $tipo === 'caja' ? ', e.tamano, e.en_usa' : ', 0 AS en_usa';
    // fallas: aviso de las abiertas (baja/media); las NO APTAS no se ofrecen.
    $sql = "SELECT e.id, e.numero, e.lugar_id, l.nombre AS lugar $extra,
                   (SELECT GROUP_CONCAT(CONCAT(f.nivel, ': ', f.descripcion) ORDER BY f.reportada_en SEPARATOR '; ')
                      FROM fallas f WHERE f.tipo = ? AND f.equipo_id = e.id AND f.estado = 'abierta') AS fallas
              FROM $tabla e JOIN lugares l ON l.id = e.lugar_id
             WHERE e.activo = 1
               AND NOT EXISTS (SELECT 1 FROM viajes v WHERE v.$col = e.id AND v.id <> ?)
               AND NOT EXISTS (SELECT 1 FROM taller t WHERE t.tipo = ? AND t.equipo_id = e.id AND t.salida IS NULL)
               AND NOT EXISTS (SELECT 1 FROM fallas f WHERE f.tipo = ? AND f.equipo_id = e.id AND f.estado = 'no_apta')";
    $params = [$tipo, $viajeId ?? 0, $tipo, $tipo];
    if ($lugarId !== null) {
        $sql .= ' AND e.lugar_id = ?';
        $params[] = $lugarId;
    }
    if ($tipo === 'caja' && $lugarId !== LUGAR_TIJUANA) {
        $sql .= ' AND e.en_usa = 0';
    }
    $st = db()->prepare($sql . ' ORDER BY l.orden, LENGTH(e.numero), e.numero');
    $st->execute($params);
    return $st->fetchAll();
}

/** Para las listas de tracto/caja: aviso de fallas abiertas (las no aptas ni siquiera aparecen). */
function equipo_aviso_falla(array $eq): string
{
    return !empty($eq['fallas']) ? ' ⚠ falla ' . $eq['fallas'] : '';
}

// ------------------------------------------------------------------ Validación

function fecha_hora_valida(string $v, string $nombre, bool $requerida): ?string
{
    $v = trim($v);
    if ($v === '') {
        if ($requerida) {
            throw new InvalidArgumentException("$nombre es obligatoria.");
        }
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d\TH:i', $v) ?: DateTime::createFromFormat('!Y-m-d H:i:s', $v);
    if (!$d) {
        throw new InvalidArgumentException("$nombre no es válida.");
    }
    return $d->format('Y-m-d H:i:s');
}

/**
 * Valida los datos del formulario de viaje. Devuelve [valores, errores].
 * $viaje: el viaje que se corrige (null en alta).
 */
function viaje_validar(array $in, array $usuario, ?array $viaje): array
{
    $errores = [];
    $val = [];
    $patioId = (int)$usuario['patio_id'];
    $txt = fn($k, $max) => mb_substr(trim(preg_replace('/\s+/u', ' ', (string)($in[$k] ?? ''))), 0, $max + 1);

    // Patio de salida (sólo en alta; después no cambia).
    if ($viaje === null) {
        $lugares = lugares_del_patio($patioId);
        $val['lugar_salida_id'] = (int)($in['lugar_salida_id'] ?? 0);
        if (!isset($lugares[$val['lugar_salida_id']])) {
            $errores['lugar_salida_id'] = 'Escoge de dónde sale.';
        }
        try {
            $val['fecha_carga'] = fecha_hora_valida((string)($in['fecha_carga'] ?? ''), 'La fecha de carga', true);
            if (strtotime($val['fecha_carga']) < time() - 86400) {
                $errores['fecha_carga'] = 'La fecha de carga ya pasó hace más de un día.';
            }
        } catch (InvalidArgumentException $ex) {
            $errores['fecha_carga'] = $ex->getMessage();
        }
    }
    $salida = $viaje ? (int)$viaje['lugar_salida_id'] : ($val['lugar_salida_id'] ?? 0);

    $val['cliente_id'] = (int)($in['cliente_id'] ?? 0);
    $st = db()->prepare('SELECT id FROM clientes WHERE id = ? AND activo = 1 AND oculto = 0');
    $st->execute([$val['cliente_id']]);
    if (!$st->fetch()) {
        $errores['cliente_id'] = 'Escoge el cliente.';
    }

    foreach (['lugar_carga' => [150, 'el lugar de carga'], 'destino' => [150, 'el destino']] as $k => [$max, $nom]) {
        $val[$k] = mb_strtoupper($txt($k, $max), 'UTF-8');
        if ($val[$k] === '') {
            $errores[$k] = "Escribe $nom.";
        } elseif (mb_strlen($val[$k]) > $max) {
            $errores[$k] = "Máximo $max caracteres.";
        }
    }
    $val['sigue_usa'] = !empty($in['sigue_usa']) ? 1 : 0;

    $val['lugar_reporte_id'] = (int)($in['lugar_reporte_id'] ?? 0);
    $st = db()->prepare('SELECT id FROM lugares WHERE id = ?');
    $st->execute([$val['lugar_reporte_id']]);
    if (!$st->fetch()) {
        $errores['lugar_reporte_id'] = 'Escoge dónde se reporta.';
    } elseif ($patioId === PATIO_TIJUANA && !isset(lugares_del_patio(PATIO_LEON)[$val['lugar_reporte_id']])) {
        $errores['lugar_reporte_id'] = 'Los viajes de Tijuana se reportan en León o México.';
    }
    if ($val['sigue_usa'] && $val['lugar_reporte_id'] !== LUGAR_TIJUANA) {
        $errores['sigue_usa'] = 'Sólo sigue a USA una caja que se reporta en Tijuana.';
    }

    foreach (['orden' => 80, 'maniobras' => 100] as $k => $max) {
        $val[$k] = $txt($k, $max);
        if (mb_strlen($val[$k]) > $max) {
            $errores[$k] = "Máximo $max caracteres.";
        }
        $val[$k] = $val[$k] === '' ? null : mb_strtoupper($val[$k], 'UTF-8');
    }

    $val['seco'] = !empty($in['seco']) ? 1 : 0;
    $val['temperatura'] = null;
    if (!$val['seco']) {
        $t = trim((string)($in['temperatura'] ?? ''));
        if ($t === '' || !preg_match('/^-?\d{1,3}$/', $t)) {
            $errores['temperatura'] = 'Escribe la temperatura en °F (número entero) o marca SECO.';
        } elseif ((int)$t < TEMP_MIN || (int)$t > TEMP_MAX) {
            $errores['temperatura'] = 'La temperatura debe estar entre ' . TEMP_MIN . ' y ' . TEMP_MAX . ' °F.';
        } else {
            $val['temperatura'] = (int)$t;
        }
    }

    try {
        $val['llegada_estimada'] = fecha_hora_valida((string)($in['llegada_estimada'] ?? ''), 'La llegada estimada', false);
        $carga = $val['fecha_carga'] ?? ($viaje['fecha_carga'] ?? null);
        if ($val['llegada_estimada'] && $carga && strtotime($val['llegada_estimada']) <= strtotime($carga)) {
            $errores['llegada_estimada'] = 'La llegada estimada debe ser después de la carga.';
        }
    } catch (InvalidArgumentException $ex) {
        $errores['llegada_estimada'] = $ex->getMessage();
    }

    // Equipo: caja obligatoria, tracto opcional; ambos del lugar de salida y libres.
    $val['caja_id'] = (int)($in['caja_id'] ?? 0);
    $val['tracto_id'] = ($in['tracto_id'] ?? '') === '' ? null : (int)$in['tracto_id'];
    if ($salida) {
        $cajas = array_column(equipo_disponible('caja', $salida, $viaje['id'] ?? null), 'id');
        if (!in_array($val['caja_id'], array_map('intval', $cajas), true)) {
            $errores['caja_id'] = 'Escoge una caja disponible de ese lugar.';
        }
        if ($val['tracto_id'] !== null) {
            $tractos = array_column(equipo_disponible('tracto', $salida, $viaje['id'] ?? null), 'id');
            if (!in_array($val['tracto_id'], array_map('intval', $tractos), true)) {
                $errores['tracto_id'] = 'Ese tracto ya no está disponible.';
            }
        }
    }
    return [$val, $errores];
}

// ------------------------------------------------------------------ Bitácoras

function bitacora_viaje(int $viajeId, string $evento, string $detalle, ?int $usuarioId): void
{
    db()->prepare('INSERT INTO bitacora_viajes (viaje_id, evento, detalle, usuario_id) VALUES (?, ?, ?, ?)')
        ->execute([$viajeId, $evento, mb_substr($detalle, 0, 1000), $usuarioId]);
}

/** Bloquea la fila del patio mientras se asigna (evita que dos personas tomen al mismo operador). */
function bloquear_fila_patio(int $patioId): void
{
    $st = db()->prepare('SELECT o.id FROM operadores o JOIN lugares l ON l.id = o.lugar_id WHERE l.patio_id = ? FOR UPDATE');
    $st->execute([$patioId]);
    $st->fetchAll();
}

/** Toma al siguiente de la fila del lugar de salida, lo saca de la fila y deja la bitácora de asignación. */
function asignar_siguiente(int $viajeId, int $patioId, int $lugarSalidaId, string $detalleViaje, int $usuarioId): array
{
    bloquear_fila_patio($patioId);
    $sig = siguiente_en_fila($patioId, $lugarSalidaId);
    if (!$sig['operador']) {
        throw new RuntimeException('No hay operador disponible en ese lugar. Puedes guardar el viaje sin operador o cambiar el lugar de salida.');
    }
    $op = $sig['operador'];
    $anterior = fila_sacar_a_viaje((int)$op['id'], $detalleViaje, $usuarioId);
    db()->prepare('UPDATE viajes SET operador_id = ?, operador_formado_anterior = ? WHERE id = ?')
        ->execute([$op['id'], $anterior, $viajeId]);
    $saltados = implode('; ', array_map(fn($s) => $s['nombre'] . ' (' . $s['motivo'] . ')', $sig['saltados']));
    db()->prepare('INSERT INTO bitacora_asignaciones (viaje_id, lugar_salida_id, le_tocaba_id, asignado_id, saltados, usuario_id) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$viajeId, $lugarSalidaId, $sig['primero_fila']['id'] ?? null, $op['id'], mb_substr($saltados, 0, 1000), $usuarioId]);
    return $sig;
}

// ------------------------------------------------------------------ Acciones

function en_transaccion(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $r = $fn();
        $pdo->commit();
        return $r;
    } catch (Throwable $ex) {
        $pdo->rollBack();
        if ($ex instanceof PDOException && $ex->getCode() === '23000') {
            throw new RuntimeException('Alguien más acaba de usar ese operador, tracto o caja. Recarga e intenta de nuevo.');
        }
        throw $ex;
    }
}

/** Alta de viaje. Devuelve el id. */
function viaje_crear(array $val, bool $sinOperador, array $usuario): int
{
    return en_transaccion(function () use ($val, $sinOperador, $usuario) {
        $pdo = db();
        $patioId = (int)$usuario['patio_id'];
        // Vuelve a bloquear y revisar caja/tracto dentro de la transacción.
        $pdo->prepare('SELECT id FROM cajas WHERE id = ? FOR UPDATE')->execute([$val['caja_id']]);
        if ($val['tracto_id']) {
            $pdo->prepare('SELECT id FROM tractos WHERE id = ? FOR UPDATE')->execute([$val['tracto_id']]);
        }
        $cols = ['patio_id', 'lugar_salida_id', 'fecha_carga', 'cliente_id', 'lugar_carga', 'destino', 'sigue_usa', 'lugar_reporte_id',
                 'orden', 'seco', 'temperatura', 'llegada_estimada', 'maniobras', 'tracto_id', 'caja_id', 'creado_por'];
        $datos = $val + ['patio_id' => $patioId, 'creado_por' => (int)$usuario['id']];
        $pdo->prepare('INSERT INTO viajes (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($cols), '?')) . ')')
            ->execute(array_map(fn($c) => $datos[$c], $cols));
        $id = (int)$pdo->lastInsertId();
        $folio = viaje_folio(['id' => $id]);

        // Una caja que estaba "en USA" y regresa cargada en este viaje deja de estar en USA.
        $pdo->prepare('UPDATE cajas SET en_usa = 0 WHERE id = ?')->execute([$val['caja_id']]);
        bitacora_viaje($id, 'alta', 'Alta del viaje' . ($sinOperador ? ' (sin operador)' : '') . ($val['tracto_id'] ? '' : ' (sin tracto)'), (int)$usuario['id']);
        if (!$sinOperador) {
            $sig = asignar_siguiente($id, $patioId, (int)$val['lugar_salida_id'], "Asignado al viaje $folio", (int)$usuario['id']);
            bitacora_viaje($id, 'operador_asignado', 'Operador: ' . $sig['operador']['nombre'] . ' (siguiente de la fila)', (int)$usuario['id']);
        }
        // El primer viaje cierra el acomodo inicial de la fila de ese patio.
        acomodo_cerrar($usuario);
        return $id;
    });
}

/**
 * Regreso en vacío (sólo Tijuana, cuando sobran tractos/cajas): sin cliente ni carga,
 * tracto obligatorio, caja opcional, operador = siguiente de la fila. Se reporta en León o México.
 * Devuelve [id, errores].
 */
function viaje_crear_vacio(array $in, array $usuario): array
{
    $err = [];
    $patioId = (int)$usuario['patio_id'];
    if ($patioId !== PATIO_TIJUANA) {
        return [0, ['general' => 'Los regresos en vacío los captura Tijuana.']];
    }
    $lugares = lugares_del_patio($patioId);
    $salida = (int)($in['lugar_salida_id'] ?? 0);
    if (!isset($lugares[$salida])) {
        $err['lugar_salida_id'] = 'Escoge de dónde sale.';
    }
    $reporte = (int)($in['lugar_reporte_id'] ?? 0);
    $destinos = lugares_del_patio(PATIO_LEON);
    if (!isset($destinos[$reporte])) {
        $err['lugar_reporte_id'] = 'Se reporta en León o México.';
    }
    try {
        $fecha = fecha_hora_valida((string)($in['fecha_carga'] ?? ''), 'La fecha de salida', true);
        if (strtotime($fecha) < time() - 86400) {
            $err['fecha_carga'] = 'La fecha de salida ya pasó hace más de un día.';
        }
        $llegada = fecha_hora_valida((string)($in['llegada_estimada'] ?? ''), 'La llegada estimada', false);
        if ($llegada && strtotime($llegada) <= strtotime($fecha)) {
            $err['llegada_estimada'] = 'La llegada estimada debe ser después de la salida.';
        }
    } catch (InvalidArgumentException $ex) {
        $err['fecha_carga'] = $ex->getMessage();
    }
    $tracto = (int)($in['tracto_id'] ?? 0);
    $caja = ($in['caja_id'] ?? '') === '' ? null : (int)$in['caja_id'];
    if (!isset($err['lugar_salida_id'])) {
        if (!in_array($tracto, array_map('intval', array_column(equipo_disponible('tracto', $salida), 'id')), true)) {
            $err['tracto_id'] = 'Escoge un tracto disponible de ese lugar.';
        }
        if ($caja !== null && !in_array($caja, array_map('intval', array_column(equipo_disponible('caja', $salida), 'id')), true)) {
            $err['caja_id'] = 'Esa caja no está disponible.';
        }
    }
    if ($err) {
        return [0, $err];
    }
    $id = en_transaccion(function () use ($salida, $reporte, $fecha, $llegada, $tracto, $caja, $lugares, $destinos, $usuario, $patioId) {
        $pdo = db();
        $pdo->prepare('SELECT id FROM tractos WHERE id = ? FOR UPDATE')->execute([$tracto]);
        if ($caja) {
            $pdo->prepare('SELECT id FROM cajas WHERE id = ? FOR UPDATE')->execute([$caja]);
        }
        $pdo->prepare("INSERT INTO viajes (patio_id, lugar_salida_id, fecha_carga, cliente_id, lugar_carga, destino, vacio, lugar_reporte_id, seco,
                       llegada_estimada, tracto_id, caja_id, creado_por) VALUES (?, ?, ?, NULL, ?, ?, 1, ?, 1, ?, ?, ?, ?)")
            ->execute([$patioId, $salida, $fecha, mb_strtoupper($lugares[$salida], 'UTF-8'), mb_strtoupper($destinos[$reporte], 'UTF-8'),
                       $reporte, $llegada, $tracto, $caja, (int)$usuario['id']]);
        $id = (int)$pdo->lastInsertId();
        $uid = (int)$usuario['id'];
        if ($caja) {
            $pdo->prepare('UPDATE cajas SET en_usa = 0 WHERE id = ?')->execute([$caja]);
        }
        bitacora_viaje($id, 'alta', 'Alta de REGRESO EN VACÍO' . ($caja ? ' con caja' : ' (sólo tracto)'), $uid);
        $sig = asignar_siguiente($id, $patioId, $salida, 'Asignado al regreso en vacío ' . viaje_folio(['id' => $id]), $uid);
        bitacora_viaje($id, 'operador_asignado', 'Operador: ' . $sig['operador']['nombre'] . ' (siguiente de la fila)', $uid);
        acomodo_cerrar($usuario);
        return $id;
    });
    return [$id, []];
}

/** Lee el viaje con bloqueo y revisa permisos/estado. */
function viaje_para_mover(int $id, array $usuario, bool $soloPorCargar): array
{
    $st = db()->prepare('SELECT * FROM viajes WHERE id = ? FOR UPDATE');
    $st->execute([$id]);
    $v = $st->fetch();
    if (!$v) {
        throw new RuntimeException('Viaje no encontrado.');
    }
    if ((int)$v['patio_id'] !== (int)$usuario['patio_id']) {
        throw new RuntimeException('Este viaje lo maneja el otro patio.');
    }
    if ($v['estado'] !== 'activo') {
        throw new RuntimeException('Este viaje ya está ' . $v['estado'] . '.');
    }
    if ($soloPorCargar && viaje_estado($v) !== 'por_cargar') {
        throw new RuntimeException('El viaje ya pasó su hora de carga; ahora sólo aplica el cambio a medio viaje.');
    }
    return $v;
}

function viaje_asignar_operador(int $id, array $usuario): string
{
    return en_transaccion(function () use ($id, $usuario) {
        $v = viaje_para_mover($id, $usuario, false);
        if ($v['operador_id']) {
            throw new RuntimeException('Este viaje ya tiene operador.');
        }
        $sig = asignar_siguiente($id, (int)$v['patio_id'], (int)$v['lugar_salida_id'], 'Asignado al viaje ' . viaje_folio($v), (int)$usuario['id']);
        bitacora_viaje($id, 'operador_asignado', 'Operador: ' . $sig['operador']['nombre'] . ' (siguiente de la fila al asignar)', (int)$usuario['id']);
        return $sig['operador']['nombre'];
    });
}

function viaje_asignar_tracto(int $id, int $tractoId, array $usuario): void
{
    en_transaccion(function () use ($id, $tractoId, $usuario) {
        $v = viaje_para_mover($id, $usuario, false);
        if ($v['tracto_id']) {
            throw new RuntimeException('Este viaje ya tiene tracto.');
        }
        $libres = array_map('intval', array_column(equipo_disponible('tracto', (int)$v['lugar_salida_id']), 'id'));
        if (!in_array($tractoId, $libres, true)) {
            throw new RuntimeException('Ese tracto ya no está disponible.');
        }
        db()->prepare('UPDATE viajes SET tracto_id = ? WHERE id = ?')->execute([$tractoId, $id]);
        $st = db()->prepare('SELECT numero FROM tractos WHERE id = ?');
        $st->execute([$tractoId]);
        bitacora_viaje($id, 'tracto_asignado', 'Tracto: ' . $st->fetchColumn(), (int)$usuario['id']);
    });
}

/** Corrección de datos mientras está por cargar. Deja en bitácora qué cambió. */
function viaje_corregir(int $id, array $val, array $usuario): void
{
    en_transaccion(function () use ($id, $val, $usuario) {
        $v = viaje_para_mover($id, $usuario, true);
        $campos = ['cliente_id', 'lugar_carga', 'destino', 'sigue_usa', 'lugar_reporte_id', 'orden', 'seco', 'temperatura',
                   'llegada_estimada', 'maniobras', 'tracto_id', 'caja_id'];
        $cambios = [];
        foreach ($campos as $c) {
            if ((string)($v[$c] ?? '') !== (string)($val[$c] ?? '')) {
                $cambios[] = "$c: '" . ($v[$c] ?? '') . "' → '" . ($val[$c] ?? '') . "'";
            }
        }
        if (!$cambios) {
            return;
        }
        $sets = implode(', ', array_map(fn($c) => "$c = ?", $campos));
        db()->prepare("UPDATE viajes SET $sets WHERE id = ?")->execute([...array_map(fn($c) => $val[$c], $campos), $id]);
        bitacora_viaje($id, 'corregido', 'Corrección: ' . implode('; ', $cambios), (int)$usuario['id']);
    });
}

function motivo_valido(string $motivo): string
{
    $motivo = trim(preg_replace('/\s+/u', ' ', $motivo));
    if ($motivo === '') {
        throw new RuntimeException('Escribe el motivo.');
    }
    return mb_substr($motivo, 0, 300);
}

function viaje_reprogramar(int $id, string $fechaCarga, string $llegada, string $motivo, array $usuario): void
{
    $motivo = motivo_valido($motivo);
    try {
        $nueva = fecha_hora_valida($fechaCarga, 'La nueva fecha de carga', true);
        $nuevaLlegada = fecha_hora_valida($llegada, 'La llegada estimada', false);
    } catch (InvalidArgumentException $ex) {
        throw new RuntimeException($ex->getMessage());
    }
    if (strtotime($nueva) < time()) {
        throw new RuntimeException('La nueva fecha de carga debe ser a futuro.');
    }
    if ($nuevaLlegada && strtotime($nuevaLlegada) <= strtotime($nueva)) {
        throw new RuntimeException('La llegada estimada debe ser después de la carga.');
    }
    en_transaccion(function () use ($id, $nueva, $nuevaLlegada, $motivo, $usuario) {
        $v = viaje_para_mover($id, $usuario, true);
        db()->prepare('UPDATE viajes SET fecha_carga = ?, llegada_estimada = ? WHERE id = ?')->execute([$nueva, $nuevaLlegada, $id]);
        $f = fn($x) => $x ? date('d/m/Y H:i', strtotime($x)) : 'sin fecha';
        bitacora_viaje($id, 'reprogramado', "Carga {$f($v['fecha_carga'])} → {$f($nueva)}; llegada {$f($v['llegada_estimada'])} → {$f($nuevaLlegada)}. Motivo: $motivo", (int)$usuario['id']);
    });
}

function viaje_cancelar(int $id, string $motivo, array $usuario): void
{
    $motivo = motivo_valido($motivo);
    en_transaccion(function () use ($id, $motivo, $usuario) {
        $v = viaje_para_mover($id, $usuario, true);
        db()->prepare("UPDATE viajes SET estado = 'cancelado', cancelado_en = NOW() WHERE id = ?")->execute([$id]);
        if ($v['operador_id']) {
            fila_regresar_a_su_lugar((int)$v['operador_id'], (string)$v['operador_formado_anterior'],
                'Viaje ' . viaje_folio($v) . ' cancelado: regresa a su lugar', (int)$usuario['id']);
        }
        bitacora_viaje($id, 'cancelado', "Cancelado. Motivo: $motivo. Operador regresa a su lugar; tracto y caja quedan libres.", (int)$usuario['id']);
    });
}

/** Poner o cambiar la llegada estimada (mientras no esté liberado). */
function viaje_llegada(int $id, string $llegada, array $usuario): void
{
    try {
        $nueva = fecha_hora_valida($llegada, 'La llegada estimada', false);
    } catch (InvalidArgumentException $ex) {
        throw new RuntimeException($ex->getMessage());
    }
    en_transaccion(function () use ($id, $nueva, $usuario) {
        $v = viaje_para_mover($id, $usuario, false);
        if ($nueva && strtotime($nueva) <= strtotime($v['fecha_carga'])) {
            throw new RuntimeException('La llegada estimada debe ser después de la carga.');
        }
        db()->prepare('UPDATE viajes SET llegada_estimada = ? WHERE id = ?')->execute([$nueva, $id]);
        $f = fn($x) => $x ? date('d/m/Y H:i', strtotime($x)) : 'sin fecha';
        bitacora_viaje($id, 'llegada_estimada', "Llegada estimada: {$f($v['llegada_estimada'])} → {$f($nueva)}", (int)$usuario['id']);
    });
}

// ------------------------------------------------------------------ Mensaje para el operador

const MESES_CORTOS = [1 => 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

function fecha_amable(string $fecha): string
{
    $ts = strtotime($fecha);
    $dia = date('Y-m-d', $ts);
    $pre = match ($dia) {
        date('Y-m-d') => 'Hoy ',
        date('Y-m-d', strtotime('+1 day')) => 'Mañana ',
        default => '',
    };
    return $pre . date('j', $ts) . '/' . MESES_CORTOS[(int)date('n', $ts)] . ' a las ' . date('H:i', $ts);
}

/** Texto del mensaje (formato de WhatsApp: *negritas*). */
function mensaje_operador(array $v): string
{
    if (!empty($v['vacio'])) {
        return implode("\n", [
            '*' . ($v['operador'] ?? 'SIN OPERADOR') . '* – *REGRESO EN VACÍO*: sale ' . fecha_amable($v['fecha_carga']),
            'De ' . $v['lugar_salida'] . ' → se reporta en ' . $v['lugar_reporte'],
            'Tracto ' . ($v['tracto'] ?? 'POR ASIGNAR') . ($v['caja'] ? ' · Caja ' . $v['caja'] . ' (vacía)' : ' · Sin caja (sólo tracto)'),
        ]);
    }
    $lineas = [
        '*' . ($v['operador'] ?? 'SIN OPERADOR') . '* – Carga: ' . fecha_amable($v['fecha_carga']),
        'Lugar de carga: ' . $v['lugar_carga'] . ' – Cliente: ' . $v['cliente'],
        'Destino: ' . $v['destino'] . ($v['sigue_usa'] ? ' (caja para USA)' : '') . ' → se reporta en ' . $v['lugar_reporte'],
        'Tracto ' . ($v['tracto'] ?? 'POR ASIGNAR') . ' · Caja ' . $v['caja'] . ' · *' . viaje_temp_texto($v) . '*',
    ];
    if ($v['orden']) {
        $lineas[] = 'Orden: ' . $v['orden'];
    }
    return implode("\n", $lineas);
}

/** Mensaje corto para preguntar cómo va (viajes ya en camino: ya tiene sus datos y papeles). */
function mensaje_seguimiento(array $v): string
{
    $nombre = explode(' ', trim((string)($v['operador'] ?? '')))[0];
    return 'Hola ' . $nombre . ', ¿cómo vas? ¿Dónde te encuentras?';
}

/**
 * Enlace que abre WhatsApp con el operador (null si no tiene celular).
 * $texto null = con los datos del viaje; '' = sólo abre la conversación, sin mensaje.
 */
function enlace_whatsapp(array $v, ?string $texto = null): ?string
{
    if (empty($v['operador_celular']) || !preg_match('/^\d{10}$/', $v['operador_celular'])) {
        return null;
    }
    $texto ??= mensaje_operador($v);
    return 'https://wa.me/52' . $v['operador_celular'] . ($texto === '' ? '' : '?text=' . rawurlencode($texto));
}
