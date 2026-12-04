<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/medio_viaje.php';
$ok = 0; $mal = 0;
function chk(string $t, bool $c) { global $ok, $mal; echo ($c ? "  OK  " : "  MAL ") . "$t\n"; $c ? $ok++ : $mal++; }
function falla(string $t, callable $f, string $esperado = '') { try { $f(); chk("$t (no falló)", false); } catch (RuntimeException $e) { chk("$t → " . $e->getMessage(), $esperado === '' || str_contains($e->getMessage(), $esperado)); } }
$pdo = db();
$pdo->exec("UPDATE operadores SET estado='disponible', motivo_no_disp=NULL, regreso_fecha=NULL, nota_no_disp=NULL WHERE estado='no_disponible'");
$pdo->exec("UPDATE taller SET salida=NOW(), nota_salida='reinicio prueba' WHERE salida IS NULL");
foreach (['cajas' => 'caja_activa', 'tractos' => 'tracto_activo'] as $t => $c) $pdo->exec("UPDATE $t SET lugar_id=1" . ($t === 'cajas' ? ', en_usa=0' : '') . " WHERE id NOT IN (SELECT $c FROM viajes WHERE $c IS NOT NULL)");
$orl = $pdo->query("SELECT * FROM usuarios WHERE usuario='orlando'")->fetch();
$casa = [1=>1,2=>1,3=>1,4=>1,5=>1,6=>2,7=>2,8=>2,9=>3,10=>3,11=>3,12=>3];
foreach ($pdo->query("SELECT id, lugar_id FROM operadores o WHERE activo=1 AND NOT EXISTS (SELECT 1 FROM viajes v WHERE v.operador_activo=o.id)") as $r) if (isset($casa[$r['id']]) && $casa[$r['id']] !== (int)$r['lugar_id']) en_transaccion(fn() => fila_formar_al_final((int)$r['id'], $casa[$r['id']], 'Reinicio de prueba', (int)$orl['id']));
$ara = $pdo->query("SELECT * FROM usuarios WHERE usuario='araceli'")->fetch();
$q = fn($sql) => $pdo->query($sql)->fetchColumn();
$cli = (int)$q("SELECT id FROM clientes WHERE oculto = 0 LIMIT 1");
$manana = date('Y-m-d\T10:00', strtotime('+1 day'));
$libre = fn($t, $l) => (int)equipo_disponible($t, $l)[0]['id'];
function nuevo($u, $salida, $reporte, $caja, $tracto, $usa = false) {
    global $cli, $manana, $pdo;
    [$val, $err] = viaje_validar(['fecha_carga' => $manana, 'cliente_id' => $cli, 'lugar_carga' => 'x', 'destino' => 'prueba f4', 'lugar_reporte_id' => $reporte,
        'orden' => '', 'temperatura' => '34', 'llegada_estimada' => '', 'maniobras' => '', 'lugar_salida_id' => $salida, 'caja_id' => $caja, 'tracto_id' => $tracto] + ($usa ? ['sigue_usa' => '1'] : []), $u, null);
    if ($err) { print_r($err); exit(1); }
    $id = viaje_crear($val, false, $u);
    return $id;
}
$enViaje = fn($id) => $pdo->exec("UPDATE viajes SET fecha_carga = NOW() - INTERVAL 1 DAY WHERE id=$id");
$cambio = ['donde' => 'hermosillo', 'cuando' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'porque' => 'falla mecánica'];

// 1. Liberar nacional (León → reporta en Tijuana), lo libera Tijuana
$c1 = $libre('caja', 1); $t1 = $libre('tracto', 1);
$v1 = nuevo($orl, 1, 3, $c1, $t1);
falla('por cargar no se libera', fn() => viaje_liberar($v1, '', '', $orl), 'por cargar');
$enViaje($v1);
falla('cambio de caja sin decir cómo va', fn() => viaje_cambiar_equipo($v1, 'caja', $cambio + ['nuevo_id' => $libre('caja', 1), 'destino_sale' => 'taller'], $orl), 'vacía o si');
falla('Tijuana no hace cambios en viaje de León', fn() => viaje_cambiar_equipo($v1, 'tracto', $cambio + ['nuevo_id' => $libre('tracto', null), 'destino_sale' => 'taller'], $ara), 'otro patio');
$op1 = (int)viaje_leer($v1)['operador_id'];
viaje_liberar($v1, '', '', $ara);
$V = viaje_leer($v1);
chk('Tijuana (patio que recibe) liberó el viaje', $V['estado'] === 'liberado');
chk('operador formado en Tijuana (lugar 3) disponible', $q("SELECT CONCAT(lugar_id,estado) FROM operadores WHERE id=$op1") === '3disponible');
chk('operador es el último de la fila de Tijuana', (int)array_slice(array_filter(fila_patio(2), fn($f) => (int)$f['lugar_id'] === 3), -1)[0]['id'] === $op1);
chk('tracto y caja disponibles en Tijuana', (int)$q("SELECT lugar_id FROM tractos WHERE id=$t1") === 3 && (int)$q("SELECT lugar_id FROM cajas WHERE id=$c1") === 3);
falla('no se libera dos veces', fn() => viaje_liberar($v1, '', '', $ara), 'liberado');

// 2. Liberar con vacaciones y caja que sigue a USA
$c2 = $libre('caja', 1); $t2 = $libre('tracto', 1);
$v2 = nuevo($orl, 1, 3, $c2, $t2, true); $enViaje($v2);
$op2 = (int)viaje_leer($v2)['operador_id'];
viaje_liberar($v2, 'vacaciones', date('Y-m-d', strtotime('+5 day')), $orl);
chk('operador no disponible (vacaciones) en Tijuana', $q("SELECT CONCAT(lugar_id,estado,motivo_no_disp) FROM operadores WHERE id=$op2") === '3no_disponiblevacaciones');
chk('caja marcada En USA', (int)$q("SELECT en_usa FROM cajas WHERE id=$c2") === 1);
chk('caja En USA se ofrece a Tijuana', in_array($c2, array_map('intval', array_column(equipo_disponible('caja', 3), 'id')), true));
chk('caja En USA NO se ofrece a León', !in_array($c2, array_map('intval', array_column(equipo_disponible('caja', 1), 'id')), true));
falla('León no marca "regresó vacía"', fn() => caja_regreso_vacia($c2, $orl), 'Tijuana');
caja_regreso_vacia($c2, $ara);
chk('regresó vacía: ya no está En USA', (int)$q("SELECT en_usa FROM cajas WHERE id=$c2") === 0);

// 3. Cambio de operador, tracto (a taller) y caja vacía
$c3 = $libre('caja', 1); $t3 = $libre('tracto', 1);
$v3 = nuevo($orl, 1, 1, $c3, $t3); $enViaje($v3);
$sale = (int)viaje_leer($v3)['operador_id'];
$reemp = (int)operadores_para_reemplazo()[0]['id'];
viaje_cambiar_operador($v3, $cambio + ['nuevo_operador_id' => $reemp, 'motivo_sale' => 'enfermedad', 'regreso_sale' => '', 'lugar_sale_id' => 2], $orl);
chk('nuevo operador en el viaje', (int)viaje_leer($v3)['operador_id'] === $reemp);
chk('el que sale: no disponible en México', $q("SELECT CONCAT(lugar_id,estado) FROM operadores WHERE id=$sale") === '2no_disponible');
falla('cambio sin dónde/por qué', fn() => viaje_cambiar_operador($v3, ['cuando' => $cambio['cuando']], $orl), 'dónde');
$tn = $libre('tracto', null);
viaje_cambiar_equipo($v3, 'tracto', $cambio + ['nuevo_id' => $tn, 'destino_sale' => 'taller'], $orl);
chk('tracto nuevo en el viaje', (int)viaje_leer($v3)['tracto_id'] === $tn);
chk('tracto viejo en taller', (int)$q("SELECT COUNT(*) FROM taller WHERE tipo='tracto' AND equipo_id=$t3 AND salida IS NULL") === 1);
chk('tracto en taller no se ofrece', !in_array($t3, array_map('intval', array_column(equipo_disponible('tracto', null), 'id')), true));
$cn = $libre('caja', null);
viaje_cambiar_equipo($v3, 'caja', $cambio + ['nuevo_id' => $cn, 'destino_sale' => '3', 'caja_como' => 'trasbordo'], $orl);
chk('trasbordo hecho; la vieja queda en Tijuana', (int)viaje_leer($v3)['caja_id'] === $cn && (int)$q("SELECT lugar_id FROM cajas WHERE id=$c3") === 3);
chk('bitácora marca TRASBORDO', (bool)$q("SELECT COUNT(*) FROM bitacora_viajes WHERE viaje_id=$v3 AND detalle LIKE '%TRASBORDO%'"));
chk('bitácora: 3 cambios a medio viaje', (int)$q("SELECT COUNT(*) FROM bitacora_viajes WHERE viaje_id=$v3 AND evento='cambio_medio_viaje'") === 3);

// 4. Taller directo
$tid = (int)$q("SELECT id FROM taller WHERE equipo_id=$t3 AND tipo='tracto' AND salida IS NULL");
falla('no mete dos veces', fn() => en_transaccion(fn() => taller_meter('tracto', $t3, 'x', null, $orl)), 'ya está');
falla('equipo en viaje no entra directo', fn() => en_transaccion(fn() => taller_meter('tracto', $tn, 'x', null, $orl)), 'viaje');
taller_sacar($tid, 'listo', $orl);
chk('salió de taller: disponible en León', in_array($t3, array_map('intval', array_column(equipo_disponible('tracto', 1), 'id')), true));
falla('no saca dos veces', fn() => taller_sacar($tid, '', $orl), 'ya no');
try { $pdo->exec("DELETE FROM taller WHERE id=$tid"); chk('taller no se borra', false); } catch (PDOException $e) { chk('taller no se borra', true); }
viaje_liberar($v3, '', '', $orl);
echo "\nResultado: $ok bien, $mal mal\n";
