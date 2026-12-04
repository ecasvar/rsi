<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/tablero.php';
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
// Escenario de varios días
$ayer   = viaje($orl, 1, 3, '-1 day 08:00', '-2 hours');       // en viaje, ATRASADO
$ayer2  = viaje($orl, 2, 1, '-1 day 15:00', '+1 day');         // en viaje a tiempo
$hoy    = viaje($orl, 1, 3, 'today 23:50', '+3 days');          // por cargar hoy
$manana = viaje($orl, 1, 1, 'tomorrow 09:00', null, true);      // por cargar mañana, sin tracto
$pasado = viaje($orl, 2, 3, '+3 days 09:00', null);             // por cargar en 3 días
$tj     = viaje($ara, 3, 1, '-3 hours', '+2 days');             // de Tijuana a León: por llegar para León
[$vac]  = viaje_crear_vacio(['lugar_salida_id' => 3, 'lugar_reporte_id' => 2, 'fecha_carga' => date('Y-m-d\TH:i', strtotime('+5 hours')), 'tracto_id' => $libre('tracto', 3)], $ara);
en_transaccion(fn() => taller_meter('tracto', $libre('tracto', 1), 'frenos', null, $orl));
$noDisp = (int)proximos_en_fila(1, 1, 1)[0]['id'];
fila_marcar_no_disponible($noDisp, 'permiso', date('Y-m-d'), '', $orl);   // regresa hoy → por confirmar

$t = tablero_datos(1);
$ids = fn($l) => array_map('intval', array_column($l, 'id'));
chk('León: por cargar = 3 (hoy, mañana, en 3 días)', $ids($t['por_cargar']) == [$hoy, $manana, $pasado]);
chk('León: 2 de ellos hoy y mañana', $t['por_cargar_hm'] === 2);
chk('León: en viaje = 2', count($t['en_viaje']) === 2);
chk('León: atrasado sólo el de ayer', $ids($t['atrasados']) === [$ayer]);
chk('León: por llegar = viaje de Tijuana y el vacío', $ids($t['por_llegar']) == [$tj, $vac] || $ids($t['por_llegar']) == [$vac, $tj]);
chk('León: por confirmar regreso aparece', in_array($noDisp, $ids($t['por_confirmar']), true));
chk('León: siguientes no incluyen al no disponible', !in_array($noDisp, array_merge(...array_map($ids, array_values($t['siguientes']))), true));
chk('operadores disponibles + no disp = fila del patio', $t['op_disponibles'] + $t['op_no_disp'] === count(fila_patio(1)));
chk('taller: 1 tracto con motivo frenos', count($t['taller']) === 1 && $t['taller'][0]['motivo'] === 'frenos');
$tractoTaller = $t['taller'][0]['numero'];
chk('tracto en taller no aparece como disponible', !in_array($tractoTaller, array_merge(...array_column($t['por_lugar'], 'tractos')), true));
$comp = $ids($t['comprometido']);
chk('comprometido: los por cargar de ambos patios (incluye vacío)', !array_diff([$hoy, $manana, $pasado, $vac], $comp) && !in_array($ayer, $comp, true));
$totalTr = (int)$pdo->query("SELECT COUNT(*) FROM tractos WHERE activo=1")->fetchColumn();
$enUso = (int)$pdo->query("SELECT COUNT(*) FROM viajes WHERE tracto_activo IS NOT NULL")->fetchColumn();
chk('tractos libres + en viaje + taller = total', count(array_merge(...array_column($t['por_lugar'], 'tractos'))) + $enUso + 1 === $totalTr);
$t2 = tablero_datos(2);
chk('Tijuana: por cargar = vacío', $ids($t2['por_cargar']) === [$vac]);
chk('Tijuana: en viaje = su viaje a León', $ids($t2['en_viaje']) === [$tj]);
chk('Tijuana: por llegar = los 3 de León que se reportan en Tijuana', count(array_intersect($ids($t2['por_llegar']), [$ayer, $hoy, $pasado])) === 3 && count($t2['por_llegar']) === 3);
chk('Tijuana: no ve viajes de León en su lista', !array_intersect($ids($t2['por_cargar']), [$hoy, $manana]));
chk('Tijuana: siguientes de Tijuana, Culiacán y Los Mochis', array_keys($t2['siguientes']) === ['Tijuana', 'Culiacán', 'Los Mochis']);
echo "\nResultado: $ok bien, $mal mal\n";
