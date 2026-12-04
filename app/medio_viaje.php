<?php
// Liberar viajes, cambios a medio viaje y taller.
declare(strict_types=1);

require_once __DIR__ . '/viajes.php';

const LUGAR_TALLER = 1; // El único taller está en León.

/** Lee el viaje con bloqueo para liberarlo o cambiarlo. $permitirReporte: el patio que lo recibe también puede. */
function viaje_en_curso(int $id, array $usuario, bool $permitirReporte): array
{
    $st = db()->prepare('SELECT v.*, lr.patio_id AS patio_reporte_id FROM viajes v JOIN lugares lr ON lr.id = v.lugar_reporte_id WHERE v.id = ? FOR UPDATE');
    $st->execute([$id]);
    $v = $st->fetch();
    if (!$v) {
        throw new RuntimeException('Viaje no encontrado.');
    }
    $patio = (int)$usuario['patio_id'];
    $puede = (int)$v['patio_id'] === $patio || ($permitirReporte && (int)$v['patio_reporte_id'] === $patio);
    if (!$puede) {
        throw new RuntimeException('Este viaje lo maneja el otro patio.');
    }
    if ($v['estado'] !== 'activo') {
        throw new RuntimeException('Este viaje ya está ' . $v['estado'] . '.');
    }
    if (viaje_estado($v) !== 'en_viaje') {
        throw new RuntimeException('El viaje todavía está por cargar; para cambios usa Corregir, Reprogramar o Cancelar.');
    }
    return $v;
}

/** Datos obligatorios de un cambio: dónde, cuándo y por qué. */
function datos_cambio(array $in): array
{
    $donde = trim(preg_replace('/\s+/u', ' ', (string)($in['donde'] ?? '')));
    $porque = trim(preg_replace('/\s+/u', ' ', (string)($in['porque'] ?? '')));
    if ($donde === '' || $porque === '') {
        throw new RuntimeException('Escribe dónde y por qué.');
    }
    try {
        $cuando = fecha_hora_valida((string)($in['cuando'] ?? ''), 'La fecha y hora del cambio', true);
    } catch (InvalidArgumentException $ex) {
        throw new RuntimeException($ex->getMessage());
    }
    if (strtotime($cuando) > time() + 3600) {
        throw new RuntimeException('La fecha del cambio no puede ser a futuro.');
    }
    return [mb_substr(mb_strtoupper($donde, 'UTF-8'), 0, 120), $cuando, mb_substr($porque, 0, 300)];
}

function numero_equipo(string $tipo, int $id): string
{
    $st = db()->prepare('SELECT numero FROM ' . ($tipo === 'tracto' ? 'tractos' : 'cajas') . ' WHERE id = ?');
    $st->execute([$id]);
    return (string)$st->fetchColumn();
}

// ------------------------------------------------------------------ Taller

function taller_meter(string $tipo, int $equipoId, string $motivo, ?int $viajeId, array $usuario): void
{
    $motivo = trim(preg_replace('/\s+/u', ' ', $motivo));
    if ($motivo === '') {
        throw new RuntimeException('Escribe el motivo del taller.');
    }
    $tabla = $tipo === 'tracto' ? 'tractos' : 'cajas';
    $col = $tipo === 'tracto' ? 'tracto_activo' : 'caja_activa';
    $st = db()->prepare("SELECT COUNT(*) FROM viajes WHERE $col = ? AND id <> ?");
    $st->execute([$equipoId, $viajeId ?? 0]);
    if ((int)$st->fetchColumn() > 0) {
        throw new RuntimeException('Ese equipo va en un viaje; se manda a taller con un cambio a medio viaje.');
    }
    try {
        db()->prepare('INSERT INTO taller (tipo, equipo_id, motivo, viaje_id, usuario_entrada) VALUES (?, ?, ?, ?, ?)')
            ->execute([$tipo, $equipoId, mb_substr($motivo, 0, 300), $viajeId, (int)$usuario['id']]);
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            throw new RuntimeException('Ese equipo ya está en taller.');
        }
        throw $ex;
    }
    // El taller está en León: ahí queda el equipo.
    db()->prepare("UPDATE $tabla SET lugar_id = ? " . ($tipo === 'caja' ? ', en_usa = 0 ' : '') . 'WHERE id = ?')->execute([LUGAR_TALLER, $equipoId]);

    // Sus fallas abiertas (si tiene) quedan cerradas: ahora las revisa el taller.
    $st = db()->prepare("SELECT id FROM fallas WHERE tipo = ? AND equipo_id = ? AND estado IN ('abierta','no_apta')");
    $st->execute([$tipo, $equipoId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $fallaId) {
        db()->prepare("UPDATE fallas SET estado = 'taller', cerrada_en = NOW(), cerrada_por = ?, nota_cierre = ? WHERE id = ?")
            ->execute([(int)$usuario['id'], 'Entró a taller (León)', $fallaId]);
        db()->prepare("INSERT INTO bitacora_fallas (falla_id, evento, detalle, usuario_id) VALUES (?, 'taller', ?, ?)")
            ->execute([$fallaId, mb_substr('Entró a taller (León): ' . $motivo, 0, 500), (int)$usuario['id']]);
    }
}

function taller_sacar(int $tallerId, string $nota, array $usuario): void
{
    en_transaccion(function () use ($tallerId, $nota, $usuario) {
        $st = db()->prepare('SELECT * FROM taller WHERE id = ? FOR UPDATE');
        $st->execute([$tallerId]);
        $t = $st->fetch();
        if (!$t || $t['salida'] !== null) {
            throw new RuntimeException('Ese equipo ya no está en taller.');
        }
        db()->prepare('UPDATE taller SET salida = NOW(), usuario_salida = ?, nota_salida = ? WHERE id = ?')
            ->execute([(int)$usuario['id'], mb_substr(trim($nota), 0, 300) ?: null, $tallerId]);
    });
}

function taller_abiertos(): array
{
    return db()->query(
        "SELECT t.*, COALESCE(tr.numero, cj.numero) AS numero, u.nombre AS usuario
           FROM taller t
           LEFT JOIN tractos tr ON t.tipo = 'tracto' AND tr.id = t.equipo_id
           LEFT JOIN cajas cj   ON t.tipo = 'caja' AND cj.id = t.equipo_id
           JOIN usuarios u ON u.id = t.usuario_entrada
          WHERE t.salida IS NULL ORDER BY t.entrada"
    )->fetchAll();
}

// ------------------------------------------------------------------ Liberar

/**
 * Libera el viaje: operador al final de la fila del lugar donde se reporta (o no disponible si pidió algo),
 * tracto y caja disponibles ahí; la caja que sigue a USA queda en Tijuana marcada "En USA".
 */
function viaje_liberar(int $id, string $motivoPidio, string $fechaRegreso, array $usuario): void
{
    if ($motivoPidio !== '' && !isset(MOTIVOS_NO_DISP[$motivoPidio])) {
        throw new RuntimeException('Motivo no válido.');
    }
    $regreso = $motivoPidio !== '' ? fecha_regreso_valida($fechaRegreso) : null;

    en_transaccion(function () use ($id, $motivoPidio, $regreso, $usuario) {
        $v = viaje_en_curso($id, $usuario, true);
        if (!$v['operador_id'] || !$v['tracto_id']) {
            throw new RuntimeException('Para liberar, el viaje debe tener operador y tracto.');
        }
        $folio = viaje_folio($v);
        $lugar = (int)$v['lugar_reporte_id'];
        $uid = (int)$usuario['id'];

        db()->prepare("UPDATE viajes SET estado = 'liberado', liberado_en = NOW(), liberado_por = ? WHERE id = ?")->execute([$uid, $id]);

        fila_formar_al_final((int)$v['operador_id'], $lugar, "Viaje $folio liberado: se forma al final", $uid);
        if ($motivoPidio !== '') {
            db()->prepare("UPDATE operadores SET estado = 'no_disponible', motivo_no_disp = ?, regreso_fecha = ? WHERE id = ?")
                ->execute([$motivoPidio, $regreso, $v['operador_id']]);
            bitacora_fila((int)$v['operador_id'], 'no_disponible', 'Al liberar pidió: ' . MOTIVOS_NO_DISP[$motivoPidio]
                . ($regreso ? ' hasta ' . date('d/m/Y', strtotime($regreso)) : ' (sin fecha)') . ' — conserva su lugar al final', $lugar, $uid);
        }
        db()->prepare('UPDATE tractos SET lugar_id = ? WHERE id = ?')->execute([$lugar, $v['tracto_id']]);
        if (!$v['caja_id']) {
            // Regreso en vacío sólo con tracto: no hay caja que mover.
        } elseif ($v['sigue_usa']) {
            db()->prepare('UPDATE cajas SET lugar_id = ?, en_usa = 1 WHERE id = ?')->execute([LUGAR_TIJUANA, $v['caja_id']]);
        } else {
            db()->prepare('UPDATE cajas SET lugar_id = ?, en_usa = 0 WHERE id = ?')->execute([$lugar, $v['caja_id']]);
        }

        $st = db()->prepare('SELECT nombre FROM lugares WHERE id = ?');
        $st->execute([$lugar]);
        $nomLugar = $st->fetchColumn();

        // Falla alta (no apta): si termina en León entra directo al taller; si no, queda no apta ahí para que la revisen.
        $avisoFallas = '';
        foreach (['tracto' => (int)$v['tracto_id'], 'caja' => (int)$v['caja_id']] as $tipo => $eqId) {
            if (!$eqId) {
                continue;
            }
            $st = db()->prepare("SELECT nivel, descripcion FROM fallas WHERE tipo = ? AND equipo_id = ? AND estado = 'no_apta' ORDER BY reportada_en LIMIT 1");
            $st->execute([$tipo, $eqId]);
            $noApta = $st->fetch();
            if (!$noApta) {
                continue;
            }
            $num = numero_equipo($tipo, $eqId);
            $quedaEnUsa = $tipo === 'caja' && $v['sigue_usa'];
            if ($lugar === LUGAR_TALLER && !$quedaEnUsa) {
                taller_meter($tipo, $eqId, "Falla alta del viaje $folio: " . $noApta['descripcion'], $id, $usuario);
                $avisoFallas .= "; $tipo $num NO APTO: entra a TALLER";
            } else {
                $avisoFallas .= "; $tipo $num NO APTO: queda en " . ($quedaEnUsa ? 'USA' : $nomLugar) . ' para revisión';
            }
        }

        bitacora_viaje($id, 'liberado', "Liberado. Operador al final de la fila en $nomLugar"
            . ($motivoPidio ? ' (no disponible: ' . MOTIVOS_NO_DISP[$motivoPidio] . ')' : '')
            . "; tracto " . numero_equipo('tracto', (int)$v['tracto_id']) . " disponible en $nomLugar"
            . (!$v['caja_id'] ? '' : '; caja ' . numero_equipo('caja', (int)$v['caja_id'])
               . ($v['sigue_usa'] ? ' sigue a USA (queda en Tijuana "En USA")' : " disponible en $nomLugar")) . $avisoFallas, $uid);
    });
}

/** Caja "En USA" que regresó vacía: vuelve a estar disponible en Tijuana. */
function caja_regreso_vacia(int $cajaId, array $usuario): void
{
    en_transaccion(function () use ($cajaId, $usuario) {
        $st = db()->prepare('SELECT en_usa FROM cajas WHERE id = ? FOR UPDATE');
        $st->execute([$cajaId]);
        if ((int)$st->fetchColumn() !== 1) {
            throw new RuntimeException('Esa caja no está marcada En USA.');
        }
        if ((int)$usuario['patio_id'] !== 2) {
            throw new RuntimeException('Las cajas de USA las maneja Tijuana.');
        }
        db()->prepare('UPDATE cajas SET en_usa = 0, lugar_id = ? WHERE id = ?')->execute([LUGAR_TIJUANA, $cajaId]);
    });
}

function cajas_en_usa(): array
{
    return db()->query('SELECT id, numero FROM cajas WHERE en_usa = 1 AND activo = 1 ORDER BY LENGTH(numero), numero')->fetchAll();
}

// ------------------------------------------------------------------ Cambios a medio viaje

/** Operadores que pueden reemplazar: disponibles de cualquier lugar (logística escoge libremente). */
function operadores_para_reemplazo(): array
{
    return db()->query(
        "SELECT o.id, o.nombre, l.nombre AS lugar FROM operadores o JOIN lugares l ON l.id = o.lugar_id
          WHERE o.activo = 1 AND o.estado = 'disponible' ORDER BY l.orden, o.formado_en"
    )->fetchAll();
}

function viaje_cambiar_operador(int $id, array $in, array $usuario): void
{
    [$donde, $cuando, $porque] = datos_cambio($in);
    $nuevoId = (int)($in['nuevo_operador_id'] ?? 0);
    $motivoSale = (string)($in['motivo_sale'] ?? '');
    if (!isset(MOTIVOS_NO_DISP[$motivoSale])) {
        throw new RuntimeException('Escoge qué pasa con el operador que sale.');
    }
    $regreso = fecha_regreso_valida((string)($in['regreso_sale'] ?? ''));
    $lugarSale = (int)($in['lugar_sale_id'] ?? 0);
    $st = db()->prepare('SELECT nombre FROM lugares WHERE id = ?');
    $st->execute([$lugarSale]);
    $nomLugarSale = $st->fetchColumn();
    if ($nomLugarSale === false) {
        throw new RuntimeException('Escoge en qué lugar queda el operador que sale.');
    }

    en_transaccion(function () use ($id, $nuevoId, $motivoSale, $regreso, $lugarSale, $nomLugarSale, $donde, $cuando, $porque, $usuario) {
        $v = viaje_en_curso($id, $usuario, false);
        if (!$v['operador_id']) {
            throw new RuntimeException('El viaje no tiene operador; usa "Asignar operador".');
        }
        if ($nuevoId === (int)$v['operador_id']) {
            throw new RuntimeException('Escoge un operador distinto.');
        }
        $uid = (int)$usuario['id'];
        $folio = viaje_folio($v);
        $saleId = (int)$v['operador_id'];
        $st = db()->prepare('SELECT nombre FROM operadores WHERE id = ?');
        $st->execute([$saleId]);
        $nomSale = $st->fetchColumn();

        // Reemplazo: sale de la fila (logística lo escogió libremente).
        $st = db()->prepare("SELECT nombre FROM operadores WHERE id = ? AND activo = 1");
        $st->execute([$nuevoId]);
        $nomNuevo = $st->fetchColumn();
        if ($nomNuevo === false) {
            throw new RuntimeException('Escoge el operador de reemplazo.');
        }
        $anterior = fila_sacar_a_viaje($nuevoId, "Reemplazo a medio viaje en $folio", $uid);
        db()->prepare('UPDATE viajes SET operador_id = ?, operador_formado_anterior = ? WHERE id = ?')->execute([$nuevoId, $anterior, $id]);

        // El que sale: formado al final del lugar escogido, no disponible.
        db()->prepare("UPDATE operadores SET estado = 'no_disponible', lugar_id = ?, formado_en = NOW(6), motivo_no_disp = ?, regreso_fecha = ?, nota_no_disp = ? WHERE id = ?")
            ->execute([$lugarSale, $motivoSale, $regreso, mb_substr("Salió del viaje $folio en $donde", 0, 200), $saleId]);
        bitacora_fila($saleId, 'no_disponible', "Sale del viaje $folio en $donde: " . MOTIVOS_NO_DISP[$motivoSale]
            . ($regreso ? ' hasta ' . date('d/m/Y', strtotime($regreso)) : ' (sin fecha)') . " — formado al final en $nomLugarSale. Motivo: $porque", $lugarSale, $uid);

        bitacora_viaje($id, 'cambio_medio_viaje', "Cambio de OPERADOR: $nomSale → $nomNuevo. Dónde: $donde. Cuándo: "
            . date('d/m/Y H:i', strtotime($cuando)) . ". Por qué: $porque. $nomSale queda no disponible (" . MOTIVOS_NO_DISP[$motivoSale] . ") en $nomLugarSale.", $uid);
    });
}

/**
 * Cambio de tracto o caja. $destinoSale: 'taller' o un lugar_id donde queda disponible.
 * La caja sólo se cambia si va vacía (confirmado por logística).
 */
function viaje_cambiar_equipo(int $id, string $tipo, array $in, array $usuario): void
{
    [$donde, $cuando, $porque] = datos_cambio($in);
    $comoVa = (string)($in['caja_como'] ?? '');
    if ($tipo === 'caja' && !in_array($comoVa, ['vacia', 'trasbordo'], true)) {
        throw new RuntimeException('Indica si la caja va vacía o si se hace trasbordo de la carga.');
    }
    $nuevoId = (int)($in['nuevo_id'] ?? 0);
    $destinoSale = (string)($in['destino_sale'] ?? '');

    en_transaccion(function () use ($id, $tipo, $comoVa, $nuevoId, $destinoSale, $donde, $cuando, $porque, $usuario) {
        $v = viaje_en_curso($id, $usuario, false);
        $col = $tipo === 'tracto' ? 'tracto_id' : 'caja_id';
        $tabla = $tipo === 'tracto' ? 'tractos' : 'cajas';
        $saleId = (int)$v[$col];
        if (!$saleId) {
            throw new RuntimeException($tipo === 'tracto' ? 'El viaje no tiene tracto; usa "Asignar tracto".' : 'Este viaje va sin caja.');
        }
        $libres = array_map('intval', array_column(equipo_disponible($tipo, null, null), 'id'));
        if (!in_array($nuevoId, $libres, true)) {
            throw new RuntimeException('Escoge un ' . $tipo . ' disponible.');
        }
        $uid = (int)$usuario['id'];
        $numSale = numero_equipo($tipo, $saleId);
        $numNuevo = numero_equipo($tipo, $nuevoId);

        db()->prepare("UPDATE viajes SET $col = ? WHERE id = ?")->execute([$nuevoId, $id]);
        if ($tipo === 'caja') {
            db()->prepare('UPDATE cajas SET en_usa = 0 WHERE id = ?')->execute([$nuevoId]);
        }

        if ($destinoSale === 'taller') {
            taller_meter($tipo, $saleId, "Cambio a medio viaje " . viaje_folio($v) . ": $porque", $id, $usuario);
            $queda = 'entra a TALLER (León)';
        } else {
            $st = db()->prepare('SELECT nombre FROM lugares WHERE id = ?');
            $st->execute([(int)$destinoSale]);
            $nomLugar = $st->fetchColumn();
            if ($nomLugar === false) {
                throw new RuntimeException('Escoge qué pasa con el ' . $tipo . ' que sale.');
            }
            db()->prepare("UPDATE $tabla SET lugar_id = ? WHERE id = ?")->execute([(int)$destinoSale, $saleId]);
            $queda = "queda disponible en $nomLugar";
        }
        bitacora_viaje($id, 'cambio_medio_viaje', 'Cambio de ' . mb_strtoupper($tipo)
            . ($tipo === 'caja' ? ($comoVa === 'trasbordo' ? ' (TRASBORDO: la carga pasó a la nueva caja)' : ' (iba vacía)') : '')
            . ": $numSale → $numNuevo. Dónde: $donde. Cuándo: "
            . date('d/m/Y H:i', strtotime($cuando)) . ". Por qué: $porque. El $tipo $numSale $queda.", $uid);
    });
}
