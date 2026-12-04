<?php
// Ajustes del sysadmin: acomodar operadores, tractos y cajas, capturar viajes que ya van en camino
// y cambiar operador / tracto / caja de un viaje. Sin motivo: en la bitácora queda "sysadmin".
declare(strict_types=1);

require_once __DIR__ . '/fallas.php';

function requerir_sysadmin(): array
{
    $u = requerir_login();
    if (!es_sysadmin($u)) {
        http_response_code(404);
        exit('No encontrado.');
    }
    return $u;
}

function lugares_todos(): array
{
    return db()->query('SELECT id, nombre FROM lugares ORDER BY orden')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function nombre_lugar(int $id): string
{
    return lugares_todos()[$id] ?? '?';
}

/** Viaje activo en el que va un operador, tracto o caja (o null). */
function viaje_activo_de(string $tipo, int $id): ?int
{
    $col = ['operador' => 'operador_activo', 'tracto' => 'tracto_activo', 'caja' => 'caja_activa'][$tipo];
    $st = db()->prepare("SELECT id FROM viajes WHERE $col = ?");
    $st->execute([$id]);
    $v = $st->fetchColumn();
    return $v === false ? null : (int)$v;
}

// ------------------------------------------------------------------ Operadores

/** Operadores del patio que no van en viaje, en el orden de la fila. */
function ajustes_operadores(int $patioId): array
{
    return fila_patio($patioId);
}

/**
 * Cambia lugar, hora de "libre desde" (su posición en la fila) y disponible / no disponible.
 * $libreDesde: 'Y-m-d\TH:i' o 'Y-m-d\TH:i:s'.
 */
function ajuste_operador(int $id, int $lugarId, string $libreDesde, string $estado, string $motivo, array $usuario): void
{
    $lugares = lugares_todos();
    if (!isset($lugares[$lugarId])) {
        throw new RuntimeException('Escoge un lugar.');
    }
    if (!in_array($estado, ['disponible', 'no_disponible'], true)) {
        throw new RuntimeException('Estado no válido.');
    }
    if ($motivo !== '' && !isset(MOTIVOS_NO_DISP[$motivo])) {
        throw new RuntimeException('Motivo no válido.');
    }
    $d = DateTime::createFromFormat('!Y-m-d\TH:i:s', $libreDesde) ?: DateTime::createFromFormat('!Y-m-d\TH:i', $libreDesde);
    if (!$d) {
        throw new RuntimeException('Escribe la fecha y hora de "libre desde".');
    }
    $formado = $d->format('Y-m-d H:i:s');

    en_transaccion(function () use ($id, $lugarId, $formado, $estado, $motivo, $usuario, $lugares) {
        $st = db()->prepare('SELECT o.*, l.nombre AS lugar FROM operadores o JOIN lugares l ON l.id = o.lugar_id WHERE o.id = ? AND o.activo = 1 FOR UPDATE');
        $st->execute([$id]);
        $o = $st->fetch();
        if (!$o) {
            throw new RuntimeException('Operador no encontrado.');
        }
        if ($o['estado'] === 'en_viaje') {
            throw new RuntimeException('Ese operador va en un viaje: cámbialo desde el viaje.');
        }
        $cambios = [];
        if ((int)$o['lugar_id'] !== $lugarId) {
            $cambios[] = "lugar {$o['lugar']} → {$lugares[$lugarId]}";
        }
        if (substr((string)$o['formado_en'], 0, 19) !== $formado) {
            $cambios[] = 'libre desde ' . date('d/m/Y H:i:s', strtotime((string)$o['formado_en'])) . ' → ' . date('d/m/Y H:i:s', strtotime($formado));
        }
        $motivoFinal = $estado === 'no_disponible' ? ($motivo !== '' ? $motivo : null) : null;
        if ($o['estado'] !== $estado || ($estado === 'no_disponible' && $o['motivo_no_disp'] !== $motivoFinal)) {
            $cambios[] = $estado === 'disponible' ? 'disponible' : 'no disponible' . ($motivoFinal ? ' (' . MOTIVOS_NO_DISP[$motivoFinal] . ')' : '');
        }
        if (!$cambios) {
            throw new RuntimeException('No cambiaste nada.');
        }
        db()->prepare('UPDATE operadores SET lugar_id = ?, formado_en = ?, estado = ?, motivo_no_disp = ?,
                       regreso_fecha = IF(? = \'disponible\', NULL, regreso_fecha), nota_no_disp = IF(? = \'disponible\', NULL, nota_no_disp) WHERE id = ?')
            ->execute([$lugarId, $formado, $estado, $motivoFinal, $estado, $estado, $id]);
        bitacora_fila($id, 'ajuste', 'Ajuste sysadmin: ' . implode('; ', $cambios), $lugarId, (int)$usuario['id']);
    });
}

// ------------------------------------------------------------------ Tractos y cajas

/** Tractos o cajas de los lugares del patio, con su situación. */
function ajustes_equipo(string $tipo, int $patioId): array
{
    [$tabla, $col] = $tipo === 'tracto' ? ['tractos', 'tracto_activo'] : ['cajas', 'caja_activa'];
    $usa = $tipo === 'caja' ? 'e.en_usa' : '0';
    $st = db()->prepare(
        "SELECT e.id, e.numero, e.lugar_id, l.nombre AS lugar, $usa AS en_usa,
                (SELECT v.id FROM viajes v WHERE v.$col = e.id) AS viaje_id,
                (SELECT t.id FROM taller t WHERE t.tipo = ? AND t.equipo_id = e.id AND t.salida IS NULL) AS taller_id,
                (SELECT COUNT(*) FROM fallas f WHERE f.tipo = ? AND f.equipo_id = e.id AND f.estado = 'no_apta') AS no_apta
           FROM $tabla e JOIN lugares l ON l.id = e.lugar_id
          WHERE e.activo = 1 AND l.patio_id = ?
          ORDER BY l.orden, LENGTH(e.numero), e.numero"
    );
    $st->execute([$tipo, $tipo, $patioId]);
    return $st->fetchAll();
}

/** Cambia lugar, "en USA" (cajas) y si está en taller. Taller sin motivo. */
function ajuste_equipo(string $tipo, int $id, int $lugarId, bool $enUsa, bool $enTaller, array $usuario): void
{
    if (!in_array($tipo, ['tracto', 'caja'], true)) {
        throw new RuntimeException('Tipo no válido.');
    }
    $lugares = lugares_todos();
    if (!isset($lugares[$lugarId])) {
        throw new RuntimeException('Escoge un lugar.');
    }
    $tabla = $tipo === 'tracto' ? 'tractos' : 'cajas';
    $uid = (int)$usuario['id'];

    en_transaccion(function () use ($tipo, $tabla, $id, $lugarId, $enUsa, $enTaller, $usuario, $uid, $lugares) {
        $st = db()->prepare("SELECT e.*, l.nombre AS lugar FROM $tabla e JOIN lugares l ON l.id = e.lugar_id WHERE e.id = ? AND e.activo = 1 FOR UPDATE");
        $st->execute([$id]);
        $eq = $st->fetch();
        if (!$eq) {
            throw new RuntimeException(ucfirst($tipo) . ' no encontrado.');
        }
        $viaje = viaje_activo_de($tipo, $id);
        if ($viaje !== null) {
            throw new RuntimeException(ucfirst($tipo) . ' ' . $eq['numero'] . ' va en el viaje ' . viaje_folio(['id' => $viaje]) . ': cámbialo desde el viaje.');
        }
        $st = db()->prepare('SELECT id FROM taller WHERE tipo = ? AND equipo_id = ? AND salida IS NULL FOR UPDATE');
        $st->execute([$tipo, $id]);
        $tallerId = $st->fetchColumn();
        $usaAntes = $tipo === 'caja' && (int)$eq['en_usa'] === 1;
        $enUsa = $tipo === 'caja' && $enUsa;

        $cambios = [];
        if ($enTaller && !$tallerId) {
            taller_meter($tipo, $id, 'Ajuste sysadmin', null, $usuario);   // queda en León, sin USA
            $cambios[] = 'entra a TALLER (León)';
        } elseif (!$enTaller && $tallerId) {
            db()->prepare('UPDATE taller SET salida = NOW(), usuario_salida = ?, nota_salida = ? WHERE id = ?')
                ->execute([$uid, 'Ajuste sysadmin', $tallerId]);
            $cambios[] = 'sale de taller';
        }
        if (!$enTaller) {
            if ((int)$eq['lugar_id'] !== $lugarId || ($tallerId && $lugarId !== LUGAR_TALLER)) {
                $cambios[] = "lugar {$eq['lugar']} → {$lugares[$lugarId]}";
            }
            if ($usaAntes !== $enUsa) {
                $cambios[] = $enUsa ? 'marcada EN USA' : 'ya no está en USA';
            }
            db()->prepare("UPDATE $tabla SET lugar_id = ?" . ($tipo === 'caja' ? ', en_usa = ?' : '') . ' WHERE id = ?')
                ->execute($tipo === 'caja' ? [$lugarId, $enUsa ? 1 : 0, $id] : [$lugarId, $id]);
        }
        if (!$cambios) {
            throw new RuntimeException('No cambiaste nada.');
        }
        db()->prepare('INSERT INTO bitacora_equipo (tipo, equipo_id, detalle, usuario_id) VALUES (?, ?, ?, ?)')
            ->execute([$tipo, $id, mb_substr('Ajuste sysadmin: ' . implode('; ', $cambios), 0, 500), $uid]);
    });
}

// ------------------------------------------------------------------ Viajes

/** Operadores que no van en viaje (cualquier lugar, disponibles o no), para escoger a mano. */
function operadores_libres_todos(): array
{
    return db()->query(
        "SELECT o.id, o.nombre, l.nombre AS lugar, o.estado FROM operadores o JOIN lugares l ON l.id = o.lugar_id
          WHERE o.activo = 1 AND o.estado <> 'en_viaje' ORDER BY l.orden, o.nombre"
    )->fetchAll();
}

/** Saca a un operador de la fila para un viaje (esté disponible o no). Devuelve su formado_en anterior. */
function sacar_operador_ajuste(int $operadorId, string $folio, int $uid): string
{
    $st = db()->prepare('SELECT estado, formado_en, lugar_id FROM operadores WHERE id = ? AND activo = 1 FOR UPDATE');
    $st->execute([$operadorId]);
    $o = $st->fetch();
    if (!$o || $o['estado'] === 'en_viaje') {
        throw new RuntimeException('Ese operador ya va en un viaje.');
    }
    db()->prepare("UPDATE operadores SET estado = 'en_viaje', formado_en = NULL, motivo_no_disp = NULL, regreso_fecha = NULL, nota_no_disp = NULL WHERE id = ?")
        ->execute([$operadorId]);
    bitacora_fila($operadorId, 'salio_a_viaje', "Ajuste sysadmin: va en el viaje $folio", (int)$o['lugar_id'], $uid);
    return (string)$o['formado_en'];
}

/**
 * Captura un viaje que ya va en camino (o por cargar) escogiendo a mano operador, tracto y caja.
 * Sin fila, sin mensaje y sin cerrar el acomodo. Cliente por omisión: ARRANQUE. Devuelve [id, errores].
 */
function viaje_en_camino_crear(array $in, array $usuario): array
{
    $err = [];
    $lugares = lugares_todos();
    $salida = (int)($in['lugar_salida_id'] ?? 0);
    $reporte = (int)($in['lugar_reporte_id'] ?? 0);
    if (!isset($lugares[$salida])) {
        $err['lugar_salida_id'] = 'Escoge de dónde salió.';
    }
    if (!isset($lugares[$reporte])) {
        $err['lugar_reporte_id'] = 'Escoge a dónde va (dónde se reporta).';
    }
    $fecha = $llegada = null;
    try {
        $fecha = fecha_hora_valida((string)($in['fecha_carga'] ?? ''), 'La fecha de salida', true);
    } catch (InvalidArgumentException $ex) {
        $err['fecha_carga'] = $ex->getMessage();
    }
    try {
        $llegada = fecha_hora_valida((string)($in['llegada_estimada'] ?? ''), 'La llegada estimada', false);
    } catch (InvalidArgumentException $ex) {
        $err['llegada_estimada'] = $ex->getMessage();
    }
    if ($fecha && $llegada && strtotime($llegada) <= strtotime($fecha)) {
        $err['llegada_estimada'] = 'La llegada debe ser después de la salida.';
    }
    $vacio = !empty($in['vacio']);
    $clienteId = null;
    if (!$vacio) {
        $clienteId = (int)($in['cliente_id'] ?? 0);
        $st = db()->prepare('SELECT id FROM clientes WHERE id = ? AND activo = 1');
        $st->execute([$clienteId]);
        if (!$st->fetch()) {
            $err['cliente_id'] = 'Escoge el cliente (o ARRANQUE).';
        }
    }
    $temp = trim((string)($in['temperatura'] ?? ''));
    if ($temp !== '' && !preg_match('/^-?\d{1,3}$/', $temp)) {
        $err['temperatura'] = 'Temperatura en °F, sólo número.';
    }
    $opId = (int)($in['operador_id'] ?? 0);
    $tracto = (int)($in['tracto_id'] ?? 0);
    $caja = ($in['caja_id'] ?? '') === '' ? null : (int)$in['caja_id'];
    if (!in_array($opId, array_map('intval', array_column(operadores_libres_todos(), 'id')), true)) {
        $err['operador_id'] = 'Escoge un operador que no vaya en otro viaje.';
    }
    if (!in_array($tracto, array_map('intval', array_column(equipo_disponible('tracto', null), 'id')), true)) {
        $err['tracto_id'] = 'Escoge un tracto libre (que no vaya en viaje ni esté en taller).';
    }
    if ($caja === null && !$vacio) {
        $err['caja_id'] = 'Escoge la caja (o marca que va sin caja).';
    } elseif ($caja !== null) {
        $libres = array_map('intval', array_column(array_merge(equipo_disponible('caja', null), equipo_disponible('caja', LUGAR_TIJUANA)), 'id'));
        if (!in_array($caja, $libres, true)) {
            $err['caja_id'] = 'Esa caja no está libre.';
        }
    }
    $sigueUsa = !empty($in['sigue_usa']) && $caja !== null;
    if ($err) {
        return [0, $err];
    }
    $destino = mb_strtoupper(trim(preg_replace('/\s+/u', ' ', (string)($in['destino'] ?? ''))), 'UTF-8');
    $destino = mb_substr($destino !== '' ? $destino : mb_strtoupper($lugares[$reporte], 'UTF-8'), 0, 150);
    $lugarCarga = mb_substr(mb_strtoupper(trim((string)($in['lugar_carga'] ?? '')), 'UTF-8') ?: 'ARRANQUE', 0, 150);
    $uid = (int)$usuario['id'];

    $id = en_transaccion(function () use ($salida, $reporte, $fecha, $llegada, $vacio, $clienteId, $temp, $opId, $tracto, $caja, $sigueUsa, $destino, $lugarCarga, $uid) {
        $pdo = db();
        $st = $pdo->prepare('SELECT patio_id FROM lugares WHERE id = ?');
        $st->execute([$salida]);
        $patioId = (int)$st->fetchColumn();
        $pdo->prepare('INSERT INTO viajes (patio_id, lugar_salida_id, fecha_carga, cliente_id, lugar_carga, destino, sigue_usa, vacio, lugar_reporte_id,
                       seco, temperatura, llegada_estimada, tracto_id, caja_id, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$patioId, $salida, $fecha, $clienteId, $lugarCarga, $destino, $sigueUsa ? 1 : 0, $vacio ? 1 : 0, $reporte,
                       $temp === '' ? 1 : 0, $temp === '' ? null : (int)$temp, $llegada, $tracto, $caja, $uid]);
        $id = (int)$pdo->lastInsertId();
        $folio = viaje_folio(['id' => $id]);
        if ($caja !== null) {
            $pdo->prepare('UPDATE cajas SET en_usa = 0 WHERE id = ?')->execute([$caja]);
        }
        $anterior = sacar_operador_ajuste($opId, $folio, $uid);
        $pdo->prepare('UPDATE viajes SET operador_id = ?, operador_formado_anterior = ? WHERE id = ?')->execute([$opId, $anterior ?: null, $id]);
        bitacora_viaje($id, 'alta', 'Capturado por sysadmin (viaje que ya iba en camino / arranque). Operador, tracto y caja escogidos a mano.', $uid);
        return $id;
    });
    return [$id, []];
}

/**
 * Cambia el operador, tracto o caja de un viaje activo, sin trámites (corregir o deshacer).
 * El operador que sale regresa a su lugar de antes en la fila; tracto o caja que sale queda donde estaba.
 */
function ajuste_viaje_equipo(int $viajeId, string $tipo, int $nuevoId, array $usuario): void
{
    if (!in_array($tipo, ['operador', 'tracto', 'caja'], true)) {
        throw new RuntimeException('Tipo no válido.');
    }
    $uid = (int)$usuario['id'];
    en_transaccion(function () use ($viajeId, $tipo, $nuevoId, $uid) {
        $st = db()->prepare('SELECT * FROM viajes WHERE id = ? FOR UPDATE');
        $st->execute([$viajeId]);
        $v = $st->fetch();
        if (!$v || $v['estado'] !== 'activo') {
            throw new RuntimeException('Sólo se ajustan viajes activos.');
        }
        $folio = viaje_folio($v);
        $col = $tipo . '_id';
        $actual = $v[$col] ? (int)$v[$col] : null;
        if ($actual === $nuevoId) {
            throw new RuntimeException('Es el mismo.');
        }
        if ($tipo === 'operador') {
            if (!in_array($nuevoId, array_map('intval', array_column(operadores_libres_todos(), 'id')), true)) {
                throw new RuntimeException('Escoge un operador que no vaya en otro viaje.');
            }
            $nomViejo = '—';
            if ($actual) {
                $st = db()->prepare('SELECT nombre, lugar_id FROM operadores WHERE id = ?');
                $st->execute([$actual]);
                $viejo = $st->fetch();
                $nomViejo = $viejo['nombre'];
                if ($v['operador_formado_anterior']) {
                    fila_regresar_a_su_lugar($actual, (string)$v['operador_formado_anterior'], "Ajuste sysadmin: sale del viaje $folio y regresa a su lugar", $uid);
                } else {
                    fila_formar_al_final($actual, (int)$viejo['lugar_id'], "Ajuste sysadmin: sale del viaje $folio", $uid);
                }
            }
            $anterior = sacar_operador_ajuste($nuevoId, $folio, $uid);
            db()->prepare('UPDATE viajes SET operador_id = ?, operador_formado_anterior = ? WHERE id = ?')->execute([$nuevoId, $anterior ?: null, $viajeId]);
            $st = db()->prepare('SELECT nombre FROM operadores WHERE id = ?');
            $st->execute([$nuevoId]);
            $texto = "operador $nomViejo → " . $st->fetchColumn();
        } else {
            $libres = equipo_disponible($tipo, null);
            if ($tipo === 'caja') {
                $libres = array_merge($libres, equipo_disponible('caja', LUGAR_TIJUANA));
            }
            if (!in_array($nuevoId, array_map('intval', array_column($libres, 'id')), true)) {
                throw new RuntimeException('Escoge un ' . $tipo . ' libre.');
            }
            db()->prepare("UPDATE viajes SET $col = ? WHERE id = ?")->execute([$nuevoId, $viajeId]);
            if ($tipo === 'caja') {
                db()->prepare('UPDATE cajas SET en_usa = 0 WHERE id = ?')->execute([$nuevoId]);
            }
            $texto = "$tipo " . ($actual ? numero_equipo($tipo, $actual) : '—') . ' → ' . numero_equipo($tipo, $nuevoId);
        }
        bitacora_viaje($viajeId, 'corregido', "Ajuste sysadmin: $texto", $uid);
    });
}
