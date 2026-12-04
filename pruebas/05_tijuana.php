<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/medio_viaje.php';
$ok = 0; $mal = 0;
function chk(string $t, bool $c) { global $ok, $mal; echo ($c ? "  OK  " : "  MAL ") . "$t\n"; $c ? $ok++ : $mal++; }
function falla(string $t, callable $f, string $esperado = '') { try { $f(); chk("$t (no falló)", false); } catch (Throwable $e) { chk("$t → " . $e->getMessage(), $esperado === '' || str_contains($e->getMessage(), $esperado)); } }
$pdo = db();
$orl = $pdo->query("SELECT * FROM usuarios WHERE usuario='orlando'")->fetch();
$ara = $pdo->query("SELECT * FROM usuarios WHERE usuario='araceli'")->fetch();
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
$manana = date('Y-m-d\T10:00', strtotime('+1 day'));
$base = ['fecha_carga' => $manana, 'cliente_id' => $cli, 'lugar_carga' => 'celaya', 'destino' => 'walmart', 'orden' => '', 'temperatura' => '34', 'llegada_estimada' => '', 'maniobras' => ''];
$libre = fn($t, $l) => (int)(equipo_disponible($t, $l)[0]['id'] ?? 0);
$enViaje = fn($id) => $pdo->exec("UPDATE viajes SET fecha_carga = NOW() - INTERVAL 1 DAY WHERE id=$id");
$ids = fn($l) => array_map('intval', array_column($l, 'id'));

// Reglas de captura de Tijuana
[, $err] = viaje_validar($base + ['lugar_salida_id' => 3, 'lugar_reporte_id' => 4, 'caja_id' => $libre('caja', 3), 'tracto_id' => ''], $ara, null);
chk('Tijuana no puede reportar en Culiacán', isset($err['lugar_reporte_id']));
[, $err] = viaje_validar($base + ['lugar_salida_id' => 3, 'lugar_reporte_id' => 2, 'sigue_usa' => '1', 'caja_id' => $libre('caja', 3), 'tracto_id' => ''], $ara, null);
chk('"sigue a USA" sólo si se reporta en Tijuana', isset($err['sigue_usa']) && !isset($err['lugar_reporte_id']));
[, $err] = viaje_validar($base + ['lugar_salida_id' => 1, 'lugar_reporte_id' => 3, 'sigue_usa' => '1', 'caja_id' => $libre('caja', 1), 'tracto_id' => ''], $orl, null);
chk('León sí manda caja a USA (se reporta en Tijuana)', !$err);

// Ciclo: León → Tijuana (caja a USA)
$caja = $libre('caja', 1); $tracto = $libre('tracto', 1);
[$val] = viaje_validar($base + ['lugar_salida_id' => 1, 'lugar_reporte_id' => 3, 'sigue_usa' => '1', 'caja_id' => $caja, 'tracto_id' => $tracto, 'llegada_estimada' => date('Y-m-d\T10:00', strtotime('+3 day'))], $orl, null);
$v1 = viaje_crear($val, false, $orl);
$op = (int)viaje_leer($v1)['operador_id'];
chk('Tijuana lo ve en "por llegar"', in_array($v1, $ids(viajes_por_llegar(2)), true));
chk('León no lo ve en su "por llegar"', !in_array($v1, $ids(viajes_por_llegar(1)), true));
$enViaje($v1);
viaje_liberar($v1, '', '', $ara);
chk('Tijuana liberó: operador en fila de Tijuana', (int)$q("SELECT lugar_id FROM operadores WHERE id=$op") === 3);
chk('caja quedó En USA', (int)$q("SELECT en_usa FROM cajas WHERE id=$caja") === 1);

// Tijuana → León con la caja que regresa de USA; el operador es el siguiente de su fila (no necesariamente el mismo)
$pdo->exec("UPDATE operadores SET formado_en = NOW(6) - INTERVAL 30 DAY WHERE id=$op"); // lo ponemos primero para seguir al mismo operador
chk('la caja de USA se ofrece a Tijuana', in_array($caja, $ids(equipo_disponible('caja', 3)), true));
[$val, $err] = viaje_validar($base + ['lugar_salida_id' => 3, 'lugar_reporte_id' => 1, 'caja_id' => $caja, 'tracto_id' => $tracto, 'destino' => 'irapuato', 'lugar_carga' => 'arvin, ca'], $ara, null);
chk('Tijuana captura el regreso cargado al sur', !$err);
$v2 = viaje_crear($val, false, $ara);
$V2 = viaje_leer($v2);
chk('mismo operador asignado (siguiente de la fila de Tijuana)', (int)$V2['operador_id'] === $op);
chk('la caja ya no está En USA', (int)$q("SELECT en_usa FROM cajas WHERE id=$caja") === 0);
chk('León lo ve en "por llegar"', in_array($v2, $ids(viajes_por_llegar(1)), true));
falla('León no corrige el viaje de Tijuana', fn() => viaje_reprogramar($v2, $manana, '', 'x', $orl));
$enViaje($v2);
viaje_liberar($v2, '', '', $orl);
chk('León liberó: operador de vuelta en la fila de León', $q("SELECT CONCAT(lugar_id,estado) FROM operadores WHERE id=$op") === '1disponible');
chk('tracto y caja disponibles en León', (int)$q("SELECT lugar_id FROM tractos WHERE id=$tracto") === 1 && (int)$q("SELECT lugar_id FROM cajas WHERE id=$caja") === 1);

// Regreso en vacío
[$id, $err] = viaje_crear_vacio(['lugar_salida_id' => 3, 'lugar_reporte_id' => 1, 'fecha_carga' => date('Y-m-d\TH:i'), 'tracto_id' => $libre('tracto', 3)], $orl);
chk('León no captura regresos en vacío', isset($err['general']));
[$id, $err] = viaje_crear_vacio(['lugar_salida_id' => 3, 'lugar_reporte_id' => 1, 'fecha_carga' => date('Y-m-d\TH:i'), 'tracto_id' => ''], $ara);
chk('vacío sin tracto no se guarda', isset($err['tracto_id']));
[$id, $err] = viaje_crear_vacio(['lugar_salida_id' => 3, 'lugar_reporte_id' => 3, 'fecha_carga' => date('Y-m-d\TH:i'), 'tracto_id' => $libre('tracto', 3)], $ara);
chk('vacío no se reporta en Tijuana', isset($err['lugar_reporte_id']));
$tv = $libre('tracto', 3);
$sigTj = siguiente_en_fila(2, 3)['operador']['nombre'];
[$vv, $err] = viaje_crear_vacio(['lugar_salida_id' => 3, 'lugar_reporte_id' => 2, 'fecha_carga' => date('Y-m-d\TH:i', strtotime('-1 hour')), 'tracto_id' => $tv], $ara);
$VV = viaje_leer($vv);
chk('vacío sólo tracto guardado, operador = siguiente de la fila', !$err && $VV['vacio'] == 1 && $VV['operador'] === $sigTj && $VV['caja_id'] === null);
chk('temperatura muestra VACÍO', viaje_temp_texto($VV) === 'VACÍO');
chk('mensaje WhatsApp de regreso en vacío', str_contains(mensaje_operador($VV), 'REGRESO EN VACÍO') && str_contains(mensaje_operador($VV), 'Sin caja'));
chk('México lo ve en "por llegar" de León', in_array($vv, $ids(viajes_por_llegar(1)), true));
falla('no se cambia caja en vacío sin caja', fn() => viaje_cambiar_equipo($vv, 'caja', ['donde' => 'x', 'cuando' => date('Y-m-d\TH:i'), 'porque' => 'x', 'caja_como' => 'vacia', 'nuevo_id' => $libre('caja', null), 'destino_sale' => '3'], $ara), 'sin caja');
$opv = (int)$VV['operador_id'];
viaje_liberar($vv, '', '', $orl);
chk('vacío liberado en México: operador y tracto en México', (int)$q("SELECT lugar_id FROM operadores WHERE id=$opv") === 2 && (int)$q("SELECT lugar_id FROM tractos WHERE id=$tv") === 2);
$cv = $libre('caja', 3);
[$vv2, $err] = viaje_crear_vacio(['lugar_salida_id' => 3, 'lugar_reporte_id' => 1, 'fecha_carga' => date('Y-m-d\TH:i', strtotime('+1 hour')), 'tracto_id' => $libre('tracto', 3), 'caja_id' => $cv], $ara);
chk('vacío con caja guardado', !$err && (int)viaje_leer($vv2)['caja_id'] === $cv);
viaje_cancelar($vv2, 'ya no sobran', $ara);
chk('vacío cancelado: caja libre otra vez', in_array($cv, $ids(equipo_disponible('caja', 3)), true));
try { $pdo->exec("INSERT INTO viajes (patio_id,lugar_salida_id,fecha_carga,lugar_carga,destino,lugar_reporte_id,seco,creado_por) VALUES (1,1,NOW(),'X','X',1,1,{$orl['id']})"); chk('la base exige cliente y caja en viaje normal', false); }
catch (PDOException $e) { chk('la base exige cliente y caja en viaje normal', true); }
echo "\nResultado: $ok bien, $mal mal\n";
