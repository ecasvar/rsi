<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/tablero.php';
require_once __DIR__ . '/../app/ajustes.php';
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
$sys = $pdo->query("SELECT * FROM usuarios WHERE usuario='sysadmin'")->fetch();
chk('existe el usuario sysadmin con rol sysadmin', $sys && es_sysadmin($sys) && !es_sysadmin($orl));
$posDe = fn($patio, $id) => (int)(array_values(array_filter(fila_patio($patio), fn($f) => (int)$f['id'] === $id))[0]['posicion'] ?? 0);

// 1. Fila: mover a un operador de posición cambiando su "libre desde".
$fila = fila_patio(1);
$cuarto = $fila[3]; $segundo = $fila[1]; $primero = $fila[0];
$hora = date('Y-m-d\TH:i:s', strtotime((string)$segundo['formado_en']) - 1);
ajuste_operador((int)$cuarto['id'], (int)$cuarto['lugar_id'], $hora, 'disponible', '', $sys);
chk('el de la posición 4 pasa a la 2', $posDe(1, (int)$cuarto['id']) === 2);
chk('bitácora de la fila: ajuste sysadmin', str_contains((string)$q("SELECT detalle FROM bitacora_fila WHERE operador_id={$cuarto['id']} AND evento='ajuste' ORDER BY id DESC LIMIT 1"), 'Ajuste sysadmin'));
chk('sin cambios: avisa', $err(fn() => ajuste_operador((int)$cuarto['id'], (int)$cuarto['lugar_id'], $hora, 'disponible', '', $sys)) === 'No cambiaste nada.');
// Cambiar de lugar (León → Tijuana) y no disponible sin motivo.
ajuste_operador((int)$primero['id'], 3, date('Y-m-d\TH:i:s', strtotime((string)$primero['formado_en'])), 'no_disponible', '', $sys);
$op = $pdo->query("SELECT * FROM operadores WHERE id={$primero['id']}")->fetch();
chk('cambió de lugar a Tijuana y quedó no disponible sin motivo', (int)$op['lugar_id'] === 3 && $op['estado'] === 'no_disponible' && $op['motivo_no_disp'] === null);
chk('ya aparece en la fila de Tijuana', $posDe(2, (int)$primero['id']) > 0 && $posDe(1, (int)$primero['id']) === 0);
ajuste_operador((int)$primero['id'], 1, date('Y-m-d\TH:i:s', strtotime((string)$primero['formado_en'])), 'disponible', '', $sys);
chk('deshacer: regresa a León, primero y disponible', $posDe(1, (int)$primero['id']) === 1);

// 2. Tractos y cajas: lugar, en USA y taller sin motivo.
$tr = $libre('tracto', 1);
ajuste_equipo('tracto', $tr, 2, false, false, $sys);
chk('tracto movido a México', (int)$q("SELECT lugar_id FROM tractos WHERE id=$tr") === 2);
ajuste_equipo('tracto', $tr, 2, false, true, $sys);
chk('tracto a taller sin motivo (queda en León)', (int)$q("SELECT COUNT(*) FROM taller WHERE tipo='tracto' AND equipo_id=$tr AND salida IS NULL") === 1 && (int)$q("SELECT lugar_id FROM tractos WHERE id=$tr") === 1);
ajuste_equipo('tracto', $tr, 2, false, false, $sys);
chk('sale de taller y queda en México', (int)$q("SELECT COUNT(*) FROM taller WHERE tipo='tracto' AND equipo_id=$tr AND salida IS NULL") === 0 && (int)$q("SELECT lugar_id FROM tractos WHERE id=$tr") === 2);
$cj = $libre('caja', 3);
ajuste_equipo('caja', $cj, 3, true, false, $sys);
chk('caja marcada en USA (no sale en las libres normales)', (int)$q("SELECT en_usa FROM cajas WHERE id=$cj") === 1 && !in_array($cj, array_map('intval', array_column(equipo_disponible('caja', 1), 'id')), true));
ajuste_equipo('caja', $cj, 3, false, false, $sys);
chk('deshacer: ya no está en USA', (int)$q("SELECT en_usa FROM cajas WHERE id=$cj") === 0);
chk('bitácora de equipo: 5 ajustes', (int)$q("SELECT COUNT(*) FROM bitacora_equipo WHERE usuario_id={$sys['id']}") === 5);

// 3. Viaje que ya iba en camino, con operador escogido a mano y cliente ARRANQUE.
$arr = (int)$q("SELECT id FROM clientes WHERE nombre='ARRANQUE'");
$elegido = (int)fila_patio(1)[2]['id'];   // no es el primero de la fila
$trV = $libre('tracto', 1); $cjV = $libre('caja', 1);
[$vid, $e] = viaje_en_camino_crear(['lugar_salida_id' => 1, 'lugar_reporte_id' => 3, 'fecha_carga' => date('Y-m-d\TH:i', strtotime('-3 days')),
    'llegada_estimada' => date('Y-m-d\TH:i', strtotime('+1 day')), 'cliente_id' => $arr, 'operador_id' => $elegido, 'tracto_id' => $trV, 'caja_id' => $cjV, 'temperatura' => ''], $sys);
$vv = $vid ? viaje_leer($vid) : null;
chk('viaje en camino capturado (salida hace 3 días)', $vid > 0 && !$e && viaje_estado($vv) === 'en_viaje');
chk('con el operador escogido, ARRANQUE y SECO', (int)$vv['operador_id'] === $elegido && $vv['cliente'] === 'ARRANQUE' && (int)$vv['seco'] === 1);
chk('el operador salió de la fila', $q("SELECT estado FROM operadores WHERE id=$elegido") === 'en_viaje');
chk('Tijuana lo ve por llegar', in_array($vid, array_map('intval', array_column(viajes_por_llegar(2), 'id')), true));
[, $e2] = viaje_en_camino_crear(['lugar_salida_id' => 1, 'lugar_reporte_id' => 3, 'fecha_carga' => date('Y-m-d\TH:i'), 'cliente_id' => $arr, 'operador_id' => $elegido, 'tracto_id' => $trV, 'caja_id' => $cjV], $sys);
chk('no deja usar el mismo operador, tracto y caja otra vez', isset($e2['operador_id'], $e2['tracto_id'], $e2['caja_id']));

// 4. Cambiar operador y tracto del viaje (deshacer): el que sale regresa a su lugar.
$otro = (int)fila_patio(1)[0]['id'];
ajuste_viaje_equipo($vid, 'operador', $otro, $sys);
chk('operador cambiado en el viaje', (int)viaje_leer($vid)['operador_id'] === $otro && $q("SELECT estado FROM operadores WHERE id=$elegido") === 'disponible');
chk('el que salió regresa a su posición (3)', $posDe(1, $elegido) === 2 || $posDe(1, $elegido) === 3);
$trN = $libre('tracto', 1);
ajuste_viaje_equipo($vid, 'tracto', $trN, $sys);
chk('tracto cambiado; el anterior queda libre', (int)viaje_leer($vid)['tracto_id'] === $trN && in_array($trV, array_map('intval', array_column(equipo_disponible('tracto', null), 'id')), true));
chk('bitácora del viaje: 2 ajustes', (int)$q("SELECT COUNT(*) FROM bitacora_viajes WHERE viaje_id=$vid AND evento='corregido'") === 2);
viaje_liberar($vid, '', '', $ara);
chk('se libera normal en Tijuana', viaje_leer($vid)['estado'] === 'liberado');

// 5. ARRANQUE no lo puede usar logística; las bitácoras no se tocan.
[, $e3] = viaje_validar(['fecha_carga' => date('Y-m-d\TH:i', strtotime('+1 day')), 'cliente_id' => $arr, 'lugar_carga' => 'x', 'destino' => 'x', 'lugar_reporte_id' => 1,
    'orden' => '', 'temperatura' => '34', 'llegada_estimada' => '', 'maniobras' => '', 'lugar_salida_id' => 1, 'caja_id' => $libre('caja', 1), 'tracto_id' => ''], $orl, null);
chk('logística no puede escoger ARRANQUE', isset($e3['cliente_id']));
$noSe = function (string $sql) use ($pdo) { try { $pdo->exec($sql); return false; } catch (PDOException $e) { return true; } };
chk('bitácora de equipo no se edita ni se borra', $noSe("UPDATE bitacora_equipo SET detalle='x'") && $noSe("DELETE FROM bitacora_equipo"));
chk('equipo en viaje no se ajusta desde Ajustes', $err(function () use ($libre, $sys, $arr, $pdo) {
    $t = $libre('tracto', 1); $c = $libre('caja', 1); $o = (int)fila_patio(1)[0]['id'];
    [$id] = viaje_en_camino_crear(['lugar_salida_id' => 1, 'lugar_reporte_id' => 2, 'fecha_carga' => date('Y-m-d\TH:i'), 'cliente_id' => $arr, 'operador_id' => $o, 'tracto_id' => $t, 'caja_id' => $c, 'temperatura' => '34'], $sys);
    ajuste_equipo('tracto', $t, 1, false, true, $sys);
}) !== '');

echo "\nResultado: $ok bien, $mal mal\n";
