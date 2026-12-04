<?php
// Reportes de falla de tractos y cajas (baja / media / alta).
declare(strict_types=1);

require_once __DIR__ . '/medio_viaje.php';

/** nivel => [nombre, qué pasa, clase de la etiqueta] */
const NIVELES_FALLA = [
    'baja'  => ['Baja', 'se sigue usando; se arregla en León cuando pase por ahí', 'text-bg-secondary'],
    'media' => ['Media', 'se sigue usando; la revisa el patio donde termina el viaje', 'text-bg-warning'],
    'alta'  => ['Alta', 'NO APTA: termina su viaje y ya no se puede escoger hasta que se arregle', 'text-bg-danger'],
];
const EJEMPLOS_FALLA = [
    'baja'  => 'ej. no cierra bien el seguro de la puerta',
    'media' => 'ej. no trae luz trasera, un espejo roto',
    'alta'  => 'ej. llanta tronada, sin luz delantera, un golpe',
];
const ESTADOS_FALLA = ['abierta' => 'Por revisar', 'no_apta' => 'No apta', 'arreglada' => 'Arreglada', 'taller' => 'Entró a taller'];

function falla_texto_corto(string $tipo, string $numero): string
{
    return ($tipo === 'tracto' ? 'Tracto ' : 'Caja ') . $numero;
}

function bitacora_falla(int $fallaId, string $evento, string $detalle, ?int $usuarioId): void
{
    db()->prepare('INSERT INTO bitacora_fallas (falla_id, evento, detalle, usuario_id) VALUES (?, ?, ?, ?)')
        ->execute([$fallaId, $evento, mb_substr($detalle, 0, 500), $usuarioId]);
}

/**
 * Reporta una falla. Si viene de un viaje, el equipo debe ser el tracto o la caja de ese viaje
 * y el viaje sigue igual (sólo se avisa). Devuelve el id de la falla.
 */
function falla_reportar(string $tipo, int $equipoId, string $nivel, string $descripcion, ?int $viajeId, array $usuario): int
{
    if (!in_array($tipo, ['tracto', 'caja'], true)) {
        throw new RuntimeException('Escoge si la falla es del tracto o de la caja.');
    }
    if (!isset(NIVELES_FALLA[$nivel])) {
        throw new RuntimeException('Escoge el nivel de la falla.');
    }
    $descripcion = trim(preg_replace('/\s+/u', ' ', $descripcion));
    if ($descripcion === '') {
        throw new RuntimeException('Escribe qué falla tiene.');
    }
    $descripcion = mb_substr($descripcion, 0, 300);
    $tabla = $tipo === 'tracto' ? 'tractos' : 'cajas';

    return en_transaccion(function () use ($tipo, $equipoId, $nivel, $descripcion, $viajeId, $usuario, $tabla) {
        $st = db()->prepare("SELECT e.id, e.numero, l.patio_id FROM $tabla e JOIN lugares l ON l.id = e.lugar_id WHERE e.id = ? AND e.activo = 1");
        $st->execute([$equipoId]);
        $eq = $st->fetch();
        if (!$eq) {
            throw new RuntimeException('Escoge un ' . $tipo . ' válido.');
        }
        $st = db()->prepare('SELECT COUNT(*) FROM taller WHERE tipo = ? AND equipo_id = ? AND salida IS NULL');
        $st->execute([$tipo, $equipoId]);
        if ((int)$st->fetchColumn() > 0) {
            throw new RuntimeException('Ese ' . $tipo . ' ya está en taller.');
        }

        $patioRevisa = (int)$eq['patio_id'];
        $folio = null;
        if ($viajeId !== null) {
            $st = db()->prepare('SELECT v.*, lr.patio_id AS patio_reporte_id FROM viajes v JOIN lugares lr ON lr.id = v.lugar_reporte_id WHERE v.id = ? FOR UPDATE');
            $st->execute([$viajeId]);
            $v = $st->fetch();
            $patio = (int)$usuario['patio_id'];
            if (!$v || ((int)$v['patio_id'] !== $patio && (int)$v['patio_reporte_id'] !== $patio)) {
                throw new RuntimeException('Viaje no encontrado.');
            }
            if ($v['estado'] !== 'activo') {
                throw new RuntimeException('Este viaje ya está ' . $v['estado'] . '.');
            }
            if ((int)($v[$tipo . '_id'] ?? 0) !== $equipoId) {
                throw new RuntimeException('Ese ' . $tipo . ' no es el de este viaje.');
            }
            $patioRevisa = (int)$v['patio_reporte_id'];   // donde termina el viaje
            $folio = viaje_folio($v);
        }
        if ($nivel === 'baja') {
            $patioRevisa = PATIO_LEON;                      // el taller grande está en León
        }
        $estado = $nivel === 'alta' ? 'no_apta' : 'abierta';
        $uid = (int)$usuario['id'];

        db()->prepare('INSERT INTO fallas (tipo, equipo_id, viaje_id, nivel, descripcion, patio_revisa_id, estado, reportada_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$tipo, $equipoId, $viajeId, $nivel, $descripcion, $patioRevisa, $estado, $uid]);
        $fallaId = (int)db()->lastInsertId();

        $quien = falla_texto_corto($tipo, (string)$eq['numero']);
        $texto = "Falla " . mb_strtoupper(NIVELES_FALLA[$nivel][0]) . " en $quien: $descripcion"
            . ($nivel === 'alta' ? ' — queda NO APTA' : '');
        bitacora_falla($fallaId, 'reportada', $texto . ($folio ? " (viaje $folio)" : ''), $uid);
        if ($viajeId !== null) {
            bitacora_viaje($viajeId, 'falla', $texto . '. El viaje sigue igual.', $uid);
        }
        return $fallaId;
    });
}

/** Lee una falla abierta (por revisar o no apta) con bloqueo. */
function falla_abierta_lock(int $id): array
{
    $st = db()->prepare("SELECT * FROM fallas WHERE id = ? AND estado IN ('abierta','no_apta') FOR UPDATE");
    $st->execute([$id]);
    $f = $st->fetch();
    if (!$f) {
        throw new RuntimeException('Esa falla ya no está abierta.');
    }
    return $f;
}

/** El patio la marca como no apta: ya no se puede escoger para ningún viaje. */
function falla_no_apta(int $id, string $nota, array $usuario): void
{
    en_transaccion(function () use ($id, $nota, $usuario) {
        $f = falla_abierta_lock($id);
        if ($f['estado'] === 'no_apta') {
            throw new RuntimeException('Esa unidad ya está como no apta.');
        }
        db()->prepare("UPDATE fallas SET estado = 'no_apta' WHERE id = ?")->execute([$id]);
        $nota = trim(preg_replace('/\s+/u', ' ', $nota));
        bitacora_falla($id, 'no_apta', 'Marcada NO APTA' . ($nota !== '' ? ": $nota" : ''), (int)$usuario['id']);
    });
}

/** Se arregló (en cualquier patio o en el camino). La nota es obligatoria. */
function falla_arreglada(int $id, string $nota, array $usuario): void
{
    $nota = trim(preg_replace('/\s+/u', ' ', $nota));
    if ($nota === '') {
        throw new RuntimeException('Escribe qué se hizo (ej. se cambió el foco).');
    }
    $nota = mb_substr($nota, 0, 300);
    en_transaccion(function () use ($id, $nota, $usuario) {
        falla_abierta_lock($id);
        $uid = (int)$usuario['id'];
        db()->prepare("UPDATE fallas SET estado = 'arreglada', cerrada_en = NOW(), cerrada_por = ?, nota_cierre = ? WHERE id = ?")
            ->execute([$uid, $nota, $id]);
        bitacora_falla($id, 'arreglada', "Arreglada: $nota", $uid);
    });
}

/** Manda la unidad al taller de León. taller_meter cierra todas sus fallas abiertas. */
function falla_a_taller(int $id, array $usuario): void
{
    en_transaccion(function () use ($id, $usuario) {
        $f = falla_abierta_lock($id);
        taller_meter($f['tipo'], (int)$f['equipo_id'], 'Falla ' . NIVELES_FALLA[$f['nivel']][0] . ': ' . $f['descripcion'], null, $usuario);
    });
}

/** Fallas abiertas (por revisar y no aptas). $patioId: sólo las que le toca revisar a ese patio. */
function fallas_abiertas(?int $patioId = null): array
{
    $sql = "SELECT f.*, COALESCE(tr.numero, cj.numero) AS numero, p.nombre AS patio_revisa, u.nombre AS reporto,
                   l.nombre AS lugar_equipo, v.id AS viaje_activo_id
              FROM fallas f
              LEFT JOIN tractos tr ON f.tipo = 'tracto' AND tr.id = f.equipo_id
              LEFT JOIN cajas cj   ON f.tipo = 'caja' AND cj.id = f.equipo_id
              JOIN lugares l ON l.id = COALESCE(tr.lugar_id, cj.lugar_id)
              JOIN patios p ON p.id = f.patio_revisa_id
              JOIN usuarios u ON u.id = f.reportada_por
              LEFT JOIN viajes v ON (f.tipo = 'tracto' AND v.tracto_activo = f.equipo_id) OR (f.tipo = 'caja' AND v.caja_activa = f.equipo_id)
             WHERE f.estado IN ('abierta','no_apta')";
    $params = [];
    if ($patioId !== null) {
        $sql .= ' AND f.patio_revisa_id = ?';
        $params[] = $patioId;
    }
    $st = db()->prepare($sql . " ORDER BY FIELD(f.nivel, 'alta', 'media', 'baja'), f.reportada_en");
    $st->execute($params);
    return $st->fetchAll();
}

/** Fallas abiertas de un tracto o caja. */
function fallas_de_equipo(string $tipo, ?int $equipoId): array
{
    if (!$equipoId) {
        return [];
    }
    $st = db()->prepare("SELECT * FROM fallas WHERE tipo = ? AND equipo_id = ? AND estado IN ('abierta','no_apta') ORDER BY FIELD(nivel, 'alta', 'media', 'baja'), reportada_en");
    $st->execute([$tipo, $equipoId]);
    return $st->fetchAll();
}
