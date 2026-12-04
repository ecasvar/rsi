<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/tablero.php';
require_once __DIR__ . '/../app/fallas.php';
$ok = 0; $mal = 0;
function chk(string $t, bool $c) { global $ok, $mal; echo ($c ? "  OK  " : "  MAL ") . "$t\n"; $c ? $ok++ : $mal++; }
$pdo = db();
$orl = $pdo->query("SELECT * FROM usuarios WHERE usuario='orlando'")->fetch();
$ara = $pdo->query("SELECT * FROM usuarios WHERE usuario='araceli'")->fetch();
// Cerrar viajes activos anteriores para empezar limpio (sólo base de pruebas)
foreach ($pdo->query("SELECT v.id, v.patio_id, v.fecha_carga FROM viajes v WHERE estado='activo'")->fetchAll() as $r) {
    $us = (int)$r['patio_id'] === 1 ? $orl : $ara;
    if (strtotime($r['fecha_carga']) > time()) viaje_cancelar((int)$r['id'], 'limpieza de prueba', $us);
    else { $pdo->exec("UPDATE viajes SET operador_id = COALESCE(operador_id, NULL) WHERE id={$r['id']}"); try { viaje_liberar((int)$r['id'], '', '', $us); } catch (RuntimeException $e) { viaje_liberar((int)$r['id'], '', '', $us === $orl ? $ara : $orl); } }
}
$q = fn($sql) => $pdo->query($sql)->fetchColumn();
// Reinicio: equipo libre y operadores a su lugar de origen
$pdo->exec("UPDATE operadores SET estado='disponible', motivo_no_disp=NULL, regreso_fecha=NULL, nota_no_disp=NULL WHERE estado='no_disponible'");
$pdo->exec("UPDATE taller SET salida=NOW(), nota_salida='reinicio prueba' WHERE salida IS NULL");
$pdo->exec("UPDATE fallas SET estado='arreglada', nota_cierre='reinicio prueba' WHERE estado IN ('abierta','no_apta')");
$casaEq = fn($n) => match ($n[0]) { '1', '5' => 1, '2', '6' => 2, '3', '7' => 3, '4', '8' => 4, default => 5 };
foreach (['cajas' => 'caja_activa', 'tractos' => 'tracto_activo'] as $t => $c)
    foreach ($pdo->query("SELECT id, numero FROM $t WHERE id NOT IN (SELECT $c FROM viajes WHERE $c IS NOT NULL)")->fetchAll() as $r)
        $pdo->exec("UPDATE $t SET lugar_id=" . $casaEq($r['numero']) . ($t === 'cajas' ? ', en_usa=0' : '') . " WHERE id={$r['id']}");
$casa = [1=>1,2=>1,3=>1,4=>1,5=>1,6=>2,7=>2,8=>2,9=>3,10=>3,11=>3,12=>3];
foreach ($pdo->query("SELECT id, lugar_id FROM operadores o WHERE activo=1 AND NOT EXISTS (SELECT 1 FROM viajes v WHERE v.operador_activo=o.id)")->fetchAll() as $r)
    if (isset($casa[$r['id']]) && $casa[$r['id']] !== (int)$r['lugar_id']) en_transaccion(fn() => fila_formar_al_final((int)$r['id'], $casa[$r['id']], 'Reinicio de prueba', (int)$orl['id']));

$cli = (int)$q("SELECT id FROM clientes WHERE oculto = 0 LIMIT 1");
$libre = fn($t, $l) => (int)(equipo_disponible($t, $l)[0]['id'] ?? 0);
function viaje(array $u, int $salida, int $reporte, string $carga, ?string $llegada, bool $sinTracto = false): int {
    global $cli, $libre, $pdo;
    [$val, $err] = viaje_validar(['fecha_carga' => date('Y-m-d\TH:i', strtotime('+1 day')), 'cliente_id' => $cli, 'lugar_carga' => 'prueba', 'destino' => 'tablero', 'lugar_reporte_id' => $reporte,
        'orden' => '', 'temperatura' => '34', 'llegada_estimada' => '', 'maniobras' => '', 'lugar_salida_id' => $salida, 'caja_id' => $libre('caja', $salida), 'tracto_id' => $sinTracto ? '' : $libre('tracto', $salida)], $u, null);
    if ($err) { print_r($err); exit(1); }
    $id = viaje_crear($val, false, $u);
    $pdo->prepare('UPDATE viajes SET fecha_carga = ?, llegada_estimada = ? WHERE id = ?')->execute([date('Y-m-d H:i', strtotime($carga)), $llegada ? date('Y-m-d H:i', strtotime($llegada)) : null, $id]);
    return $id;
}

$err = function (callable $f): string { try { $f(); return ''; } catch (RuntimeException $e) { return $e->getMessage(); } };
$disp = fn($t, $id) => in_array($id, array_map('intval', array_column(equipo_disponible($t, null), 'id')), true);
$fal = fn($id) => $pdo->query("SELECT * FROM fallas WHERE id=" . (int)$id)->fetch();

// 1. Falla baja de un tracto parado en León: se sigue usando, la revisa León, sale con aviso.
$trB = $libre('tracto', 1);
$fB = falla_reportar('tracto', $trB, 'baja', 'seguro de puerta', null, $orl);
chk('baja: abierta y la revisa León', $fal($fB)['estado'] === 'abierta' && (int)$fal($fB)['patio_revisa_id'] === 1);
$eqB = array_values(array_filter(equipo_disponible('tracto', 1), fn($e) => (int)$e['id'] === $trB));
chk('baja: sigue disponible con aviso', $eqB && str_contains(equipo_aviso_falla($eqB[0]), 'baja: seguro de puerta'));
chk('validación: sin descripción', $err(fn() => falla_reportar('tracto', $trB, 'media', '  ', null, $orl)) !== '');
chk('validación: nivel inválido', $err(fn() => falla_reportar('tracto', $trB, 'grave', 'x', null, $orl)) !== '');

// 2. Viaje León → Tijuana en camino: media en la caja y alta en el tracto. El viaje sigue igual.
$v1 = viaje($orl, 1, 3, '-1 day', '+1 day');
$r1 = viaje_leer($v1);
$fM = falla_reportar('caja', (int)$r1['caja_id'], 'media', 'luz trasera', $v1, $orl);
$fA = falla_reportar('tracto', (int)$r1['tracto_id'], 'alta', 'llanta tronada', $v1, $orl);
chk('media del viaje: la revisa Tijuana (donde termina)', (int)$fal($fM)['patio_revisa_id'] === 2 && $fal($fM)['estado'] === 'abierta');
chk('alta: queda NO APTA de inmediato', $fal($fA)['estado'] === 'no_apta');
$r1b = viaje_leer($v1);
chk('el viaje sigue igual (mismo tracto y caja, activo)', $r1b['estado'] === 'activo' && $r1b['tracto_id'] === $r1['tracto_id'] && $r1b['caja_id'] === $r1['caja_id']);
chk('bitácora del viaje anota las 2 fallas', (int)$q("SELECT COUNT(*) FROM bitacora_viajes WHERE viaje_id=$v1 AND evento='falla'") === 2);
chk('no se puede reportar un equipo que no es del viaje', $err(fn() => falla_reportar('tracto', $libre('tracto', 3), 'baja', 'x', $v1, $orl)) !== '');
chk('Tijuana ve las fallas que le tocan', count(array_filter(fallas_abiertas(2), fn($f) => (int)$f['id'] === $fM)) === 1);
chk('baja desde un viaje a Tijuana la revisa León', (int)$fal(falla_reportar('caja', (int)$r1['caja_id'], 'baja', 'calcomanía', $v1, $orl))['patio_revisa_id'] === 1);

// 3. Se libera en Tijuana: el tracto NO APTO queda en Tijuana sin poder usarse; la caja con falla media sí.
viaje_liberar($v1, '', '', $ara);
chk('tracto no apto: queda en Tijuana', (int)$q("SELECT lugar_id FROM tractos WHERE id={$r1['tracto_id']}") === 3);
chk('tracto no apto: no disponible y sin taller', !$disp('tracto', (int)$r1['tracto_id']) && (int)$q("SELECT COUNT(*) FROM taller WHERE salida IS NULL AND tipo='tracto' AND equipo_id={$r1['tracto_id']}") === 0);
chk('caja con falla media: disponible en Tijuana', $disp('caja', (int)$r1['caja_id']));
chk('bitácora del liberado avisa NO APTO', str_contains((string)$q("SELECT detalle FROM bitacora_viajes WHERE viaje_id=$v1 AND evento='liberado'"), 'NO APTO'));

// 4. Arreglada (nota obligatoria) en Tijuana: el tracto vuelve a estar disponible.
chk('arreglada sin nota: error', $err(fn() => falla_arreglada($fA, ' ', $ara)) !== '');
falla_arreglada($fA, 'se cambió la llanta', $ara);
chk('arreglada: cerrada con nota y disponible', $fal($fA)['estado'] === 'arreglada' && $fal($fA)['nota_cierre'] === 'se cambió la llanta' && $disp('tracto', (int)$r1['tracto_id']));
chk('ya cerrada no se vuelve a cerrar', $err(fn() => falla_arreglada($fA, 'otra', $ara)) !== '');

// 5. Media → el patio la marca NO APTA → no se ofrece → mandar a taller la cierra.
falla_no_apta($fM, 'mejor no usarla', $ara);
chk('no apta: ya no se ofrece', $fal($fM)['estado'] === 'no_apta' && !$disp('caja', (int)$r1['caja_id']));
falla_a_taller($fM, $ara);
chk('a taller: entra al taller de León y la falla queda cerrada', (int)$q("SELECT COUNT(*) FROM taller WHERE salida IS NULL AND tipo='caja' AND equipo_id={$r1['caja_id']}") === 1
    && $fal($fM)['estado'] === 'taller' && (int)$q("SELECT lugar_id FROM cajas WHERE id={$r1['caja_id']}") === 1);
chk('taller cerró también la falla baja de esa caja', (int)$q("SELECT COUNT(*) FROM fallas WHERE tipo='caja' AND equipo_id={$r1['caja_id']} AND estado IN ('abierta','no_apta')") === 0);
chk('no se reporta falla de algo en taller', $err(fn() => falla_reportar('caja', (int)$r1['caja_id'], 'baja', 'x', null, $orl)) !== '');

// 6. Viaje Tijuana → León con caja de falla alta: al liberar en León entra directo a taller.
$v2 = viaje($ara, 3, 1, '-1 day', '+1 day');
$r2 = viaje_leer($v2);
$fA2 = falla_reportar('caja', (int)$r2['caja_id'], 'alta', 'golpe en la puerta', $v2, $ara);
chk('alta en viaje a León: la revisa León', (int)$fal($fA2)['patio_revisa_id'] === 1);
viaje_liberar($v2, '', '', $orl);
chk('liberado en León: la caja entra a taller', (int)$q("SELECT COUNT(*) FROM taller WHERE salida IS NULL AND tipo='caja' AND equipo_id={$r2['caja_id']} AND viaje_id=$v2") === 1);
chk('la falla alta queda cerrada como taller', $fal($fA2)['estado'] === 'taller');
chk('el tracto sin falla queda disponible en León', $disp('tracto', (int)$r2['tracto_id']));

// 7. Patios: el otro patio no puede reportar en un viaje que no es suyo ni lo recibe.
$v3 = viaje($orl, 1, 2, '-1 day', '+1 day');   // León → México: Tijuana no tiene nada que ver
$r3 = viaje_leer($v3);
chk('Tijuana no reporta en viaje León→México', $err(fn() => falla_reportar('tracto', (int)$r3['tracto_id'], 'baja', 'x', $v3, $ara)) !== '');

// 8. Las bitácoras de fallas no se editan ni se borran.
$noSe = function (string $sql) use ($pdo) { try { $pdo->exec($sql); return false; } catch (PDOException $e) { return true; } };
chk('bitácora de fallas no se edita', $noSe("UPDATE bitacora_fallas SET detalle='x' WHERE falla_id=$fB"));
chk('bitácora de fallas no se borra', $noSe("DELETE FROM bitacora_fallas WHERE falla_id=$fB"));
chk('reporte de falla no se borra', $noSe("DELETE FROM fallas WHERE id=$fB"));
chk('cada paso quedó en la bitácora (reportada, no apta, taller)', (int)$q("SELECT COUNT(*) FROM bitacora_fallas WHERE falla_id=$fM") === 3);

echo "\nResultado: $ok bien, $mal mal\n";
