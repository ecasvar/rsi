<?php
// Fila (rol de turnos) de operadores: consulta, siguiente en turno y movimientos con bitácora.
declare(strict_types=1);

const MOTIVOS_NO_DISP = [
    'vacaciones'  => 'Vacaciones',
    'incapacidad' => 'Incapacidad',
    'enfermedad'  => 'Enfermedad',
    'permiso'     => 'Permiso',
];

/**
 * Fila del patio, en orden. Incluye a los no disponibles (conservan su lugar) y marca a los "por confirmar regreso".
 * No incluye a los que van en viaje ni a los inactivos.
 */
function fila_patio(int $patioId): array
{
    $st = db()->prepare(
        "SELECT o.id, o.nombre, o.celular, o.lugar_id, l.nombre AS lugar, o.estado, o.formado_en,
                o.motivo_no_disp, o.regreso_fecha, o.nota_no_disp,
                (o.estado = 'no_disponible' AND o.regreso_fecha IS NOT NULL AND o.regreso_fecha <= CURDATE()) AS por_confirmar
           FROM operadores o
           JOIN lugares l ON l.id = o.lugar_id
          WHERE l.patio_id = ? AND o.activo = 1 AND o.estado <> 'en_viaje'
          ORDER BY o.formado_en, o.id"
    );
    $st->execute([$patioId]);
    $filas = $st->fetchAll();
    $n = 0;
    foreach ($filas as &$f) {
        $f['posicion'] = ++$n;
        $f['por_confirmar'] = (bool)$f['por_confirmar'];
    }
    return $filas;
}

/** Texto corto del estado de un renglón de la fila. */
function fila_estado_texto(array $f): string
{
    if ($f['estado'] === 'disponible') {
        return 'Disponible';
    }
    $motivo = MOTIVOS_NO_DISP[$f['motivo_no_disp']] ?? 'No disponible';
    if ($f['por_confirmar']) {
        return "Por confirmar regreso ($motivo)";
    }
    return $f['regreso_fecha'] ? $motivo . ' hasta ' . date('d/m/Y', strtotime($f['regreso_fecha'])) : $motivo . ' (sin fecha)';
}

/**
 * Siguiente operador para un viaje que sale de $lugarId (regla del patio de salida):
 * el primero de la fila que esté en ese lugar y disponible.
 * Devuelve ['operador' => fila|null, 'saltados' => [[nombre, motivo]...], 'primero_fila' => fila|null].
 */
function siguiente_en_fila(int $patioId, int $lugarId): array
{
    $fila = fila_patio($patioId);
    $saltados = [];
    $primeroFila = null;
    foreach ($fila as $f) {
        $libre = $f['estado'] === 'disponible';
        if ($libre && $primeroFila === null) {
            $primeroFila = $f;
        }
        if ((int)$f['lugar_id'] !== $lugarId) {
            continue;
        }
        if ($libre) {
            return ['operador' => $f, 'saltados' => $saltados, 'primero_fila' => $primeroFila ?? $f];
        }
        $saltados[] = ['id' => $f['id'], 'nombre' => $f['nombre'], 'motivo' => fila_estado_texto($f)];
    }
    return ['operador' => null, 'saltados' => $saltados, 'primero_fila' => $primeroFila];
}

/** Los próximos N disponibles de un lugar después del siguiente (para "después siguen"). */
function proximos_en_fila(int $patioId, ?int $lugarId, int $cuantos = 3): array
{
    $res = [];
    foreach (fila_patio($patioId) as $f) {
        if ($f['estado'] !== 'disponible' || ($lugarId !== null && (int)$f['lugar_id'] !== $lugarId)) {
            continue;
        }
        $res[] = $f;
        if (count($res) >= $cuantos) {
            break;
        }
    }
    return $res;
}

function bitacora_fila(int $operadorId, string $evento, string $detalle, ?int $lugarId, ?int $usuarioId): void
{
    db()->prepare('INSERT INTO bitacora_fila (operador_id, evento, detalle, lugar_id, usuario_id) VALUES (?, ?, ?, ?, ?)')
        ->execute([$operadorId, $evento, mb_substr($detalle, 0, 255), $lugarId, $usuarioId]);
}

/** Lee y bloquea al operador, revisando que sea del patio del usuario. Lanza excepción con mensaje para pantalla. */
function operador_para_mover(int $operadorId, int $patioId): array
{
    $st = db()->prepare(
        'SELECT o.*, l.patio_id FROM operadores o JOIN lugares l ON l.id = o.lugar_id WHERE o.id = ? FOR UPDATE'
    );
    $st->execute([$operadorId]);
    $o = $st->fetch();
    if (!$o || !$o['activo']) {
        throw new RuntimeException('Operador no encontrado.');
    }
    if ((int)$o['patio_id'] !== $patioId) {
        throw new RuntimeException('Este operador es de otro patio; sólo ese patio lo puede mover.');
    }
    return $o;
}

/** Valida una fecha AAAA-MM-DD (o vacía = sin fecha). */
function fecha_regreso_valida(?string $fecha): ?string
{
    $fecha = trim((string)$fecha);
    if ($fecha === '') {
        return null;
    }
    $d = DateTime::createFromFormat('!Y-m-d', $fecha);
    if (!$d || $d->format('Y-m-d') !== $fecha) {
        throw new RuntimeException('La fecha de regreso no es válida.');
    }
    if ($fecha < date('Y-m-d')) {
        throw new RuntimeException('La fecha de regreso no puede ser anterior a hoy.');
    }
    return $fecha;
}

function fila_marcar_no_disponible(int $operadorId, string $motivo, ?string $fecha, string $nota, array $usuario): void
{
    if (!isset(MOTIVOS_NO_DISP[$motivo])) {
        throw new RuntimeException('Escoge el motivo.');
    }
    $fecha = fecha_regreso_valida($fecha);
    $nota = trim(preg_replace('/\s+/u', ' ', $nota));
    if (mb_strlen($nota) > 200) {
        throw new RuntimeException('La nota es muy larga (máximo 200).');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = operador_para_mover($operadorId, (int)$usuario['patio_id']);
        if ($o['estado'] === 'en_viaje') {
            throw new RuntimeException('Va en viaje; se marca al liberar el viaje o con un cambio a medio viaje.');
        }
        $pdo->prepare("UPDATE operadores SET estado = 'no_disponible', motivo_no_disp = ?, regreso_fecha = ?, nota_no_disp = ? WHERE id = ?")
            ->execute([$motivo, $fecha, $nota ?: null, $operadorId]);
        $det = MOTIVOS_NO_DISP[$motivo] . ($fecha ? ' hasta ' . date('d/m/Y', strtotime($fecha)) : ' (sin fecha)') . ($nota ? " — $nota" : '');
        bitacora_fila($operadorId, 'no_disponible', $det, (int)$o['lugar_id'], (int)$usuario['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function fila_cambiar_fecha(int $operadorId, ?string $fecha, array $usuario): void
{
    $fecha = fecha_regreso_valida($fecha);
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = operador_para_mover($operadorId, (int)$usuario['patio_id']);
        if ($o['estado'] !== 'no_disponible') {
            throw new RuntimeException('Sólo se cambia la fecha de un operador no disponible.');
        }
        $pdo->prepare('UPDATE operadores SET regreso_fecha = ? WHERE id = ?')->execute([$fecha, $operadorId]);
        $antes = $o['regreso_fecha'] ? date('d/m/Y', strtotime($o['regreso_fecha'])) : 'sin fecha';
        $despues = $fecha ? date('d/m/Y', strtotime($fecha)) : 'sin fecha';
        bitacora_fila($operadorId, 'cambio_fecha', "Regreso: $antes → $despues", (int)$o['lugar_id'], (int)$usuario['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/** "Ya se reportó": vuelve a disponible conservando su lugar en la fila. */
function fila_confirmar_regreso(int $operadorId, array $usuario): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $o = operador_para_mover($operadorId, (int)$usuario['patio_id']);
        if ($o['estado'] !== 'no_disponible') {
            throw new RuntimeException('Este operador ya estaba disponible.');
        }
        $pdo->prepare("UPDATE operadores SET estado = 'disponible', motivo_no_disp = NULL, regreso_fecha = NULL, nota_no_disp = NULL WHERE id = ?")
            ->execute([$operadorId]);
        bitacora_fila($operadorId, 'regreso_confirmado', 'Ya se reportó (conserva su lugar en la fila)', (int)$o['lugar_id'], (int)$usuario['id']);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

// ------------------------------------------------------------------ Para la fase 3 (viajes)
// Deben llamarse dentro de una transacción abierta por quien captura el viaje.

/** Saca al operador de la fila (va en viaje). Devuelve su formado_en anterior para poder regresarlo si se cancela. */
function fila_sacar_a_viaje(int $operadorId, string $detalle, ?int $usuarioId): string
{
    $st = db()->prepare('SELECT estado, formado_en, lugar_id FROM operadores WHERE id = ? FOR UPDATE');
    $st->execute([$operadorId]);
    $o = $st->fetch();
    if (!$o || $o['estado'] !== 'disponible') {
        throw new RuntimeException('El operador ya no está disponible; recarga la pantalla.');
    }
    db()->prepare("UPDATE operadores SET estado = 'en_viaje', formado_en = NULL WHERE id = ?")->execute([$operadorId]);
    bitacora_fila($operadorId, 'salio_a_viaje', $detalle, (int)$o['lugar_id'], $usuarioId);
    return (string)$o['formado_en'];
}

/** Viaje cancelado: el operador regresa a su mismo lugar en la fila. */
function fila_regresar_a_su_lugar(int $operadorId, string $formadoEnAnterior, string $detalle, ?int $usuarioId): void
{
    db()->prepare("UPDATE operadores SET estado = 'disponible', formado_en = ? WHERE id = ? AND estado = 'en_viaje'")
        ->execute([$formadoEnAnterior, $operadorId]);
    $st = db()->prepare('SELECT lugar_id FROM operadores WHERE id = ?');
    $st->execute([$operadorId]);
    bitacora_fila($operadorId, 'regreso_a_su_lugar', $detalle, (int)$st->fetchColumn(), $usuarioId);
}

/** Viaje liberado: se forma al final de la fila del patio que maneja $lugarId. */
function fila_formar_al_final(int $operadorId, int $lugarId, string $detalle, ?int $usuarioId): void
{
    db()->prepare("UPDATE operadores SET estado = 'disponible', lugar_id = ?, formado_en = NOW(6) WHERE id = ?")
        ->execute([$lugarId, $operadorId]);
    bitacora_fila($operadorId, 'formado', $detalle, $lugarId, $usuarioId);
}

// ------------------------------------------------------------------ Acomodo inicial

function acomodo_abierto(int $patioId): bool
{
    $st = db()->prepare('SELECT valor FROM parametros WHERE clave = ?');
    $st->execute(["acomodo_cerrado_patio_$patioId"]);
    return $st->fetchColumn() === false;
}

/** Reordena la fila del patio según la lista de ids (en el orden nuevo). Sólo mientras el acomodo esté abierto. */
function acomodo_guardar(array $idsEnOrden, array $usuario): void
{
    $patioId = (int)$usuario['patio_id'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        if (!acomodo_abierto($patioId)) {
            throw new RuntimeException('El acomodo inicial ya está cerrado; la fila sólo cambia con viajes.');
        }
        $actual = array_map(fn($f) => (int)$f['id'], fila_patio($patioId));
        $nuevo = array_map('intval', $idsEnOrden);
        $ordenado = $nuevo;
        sort($ordenado);
        $copia = $actual;
        sort($copia);
        if ($ordenado !== $copia) {
            throw new RuntimeException('La fila cambió mientras la acomodabas; recarga la pantalla.');
        }
        $base = new DateTimeImmutable('now');
        $upd = $pdo->prepare('UPDATE operadores SET formado_en = ? WHERE id = ?');
        foreach ($nuevo as $i => $id) {
            $upd->execute([$base->modify('-' . (count($nuevo) - $i) . ' seconds')->format('Y-m-d H:i:s.u'), $id]);
            $antes = array_search($id, $actual, true) + 1;
            if ($antes !== $i + 1) {
                bitacora_fila($id, 'acomodo_inicial', "Acomodo inicial: lugar $antes → " . ($i + 1), null, (int)$usuario['id']);
            }
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

function acomodo_cerrar(array $usuario): void
{
    db()->prepare('INSERT IGNORE INTO parametros (clave, valor) VALUES (?, ?)')
        ->execute(['acomodo_cerrado_patio_' . (int)$usuario['patio_id'], date('Y-m-d H:i:s') . ' por ' . $usuario['usuario']]);
}
