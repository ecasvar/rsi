<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/viajes.php';
$ok = 0; $mal = 0;
function chk(string $t, bool $c) { global $ok, $mal; echo ($c ? "  OK  " : "  MAL ") . "$t\n"; $c ? $ok++ : $mal++; }
function falla(string $t, callable $f, string $esperado = '') { try { $f(); chk("$t (no falló)", false); } catch (RuntimeException $e) { chk("$t → " . $e->getMessage(), $esperado === '' || str_contains($e->getMessage(), $esperado)); } }
$pdo = db();
// Datos limpios: todos disponibles, sin viajes
$pdo->exec("UPDATE operadores SET estado='disponible', motivo_no_disp=NULL, regreso_fecha=NULL, nota_no_disp=NULL WHERE estado='no_disponible'");
$pdo->exec("UPDATE operadores SET activo=0 WHERE nombre='NUEVO PRUEBA'");
$orl = $pdo->query("SELECT u.*, p.nombre patio FROM usuarios u JOIN patios p ON p.id=u.patio_id WHERE usuario='orlando'")->fetch();
$ara = $pdo->query("SELECT u.*, p.nombre patio FROM usuarios u JOIN patios p ON p.id=u.patio_id WHERE usuario='araceli'")->fetch();
$q = fn($sql) => $pdo->query($sql)->fetchColumn();
$cli = (int)$q("SELECT id FROM clientes WHERE oculto = 0 LIMIT 1");
$caja = fn($n) => (int)$q("SELECT id FROM cajas WHERE numero='$n'");
$tracto = fn($n) => (int)$q("SELECT id FROM tractos WHERE numero='$n'");
$opn = fn($id) => $q("SELECT nombre FROM operadores WHERE id=" . (int)$id);
$manana = date('Y-m-d\T10:00', strtotime('+1 day'));
$base = ['fecha_carga' => $manana, 'cliente_id' => $cli, 'lugar_carga' => 'celaya, gto', 'destino' => 'walmart culiacan', 'lugar_reporte_id' => 3,
         'orden' => '12345', 'temperatura' => '34', 'llegada_estimada' => date('Y-m-d\T18:00', strtotime('+3 day')), 'maniobras' => ''];

$primeroLeon = siguiente_en_fila(1, 1)['operador']['nombre'];
[$val, $err] = viaje_validar($base + ['lugar_salida_id' => 1, 'caja_id' => $caja('501'), 'tracto_id' => $tracto('101')], $orl, null);
chk('validación correcta sin errores', !$err);
chk('lugar de carga en mayúsculas', $val['lugar_carga'] === 'CELAYA, GTO');
$v1 = viaje_crear($val, false, $orl);
$V1 = viaje_leer($v1);
chk("viaje 1 (León) asignado al primero de León: $primeroLeon", $V1['operador'] === $primeroLeon);
chk('estado por cargar', viaje_estado($V1) === 'por_cargar');
chk('operador salió de la fila', !in_array($V1['operador_id'], array_column(fila_patio(1), 'id')));
chk('acomodo de León quedó cerrado', !acomodo_abierto(1));
chk('tracto 101 ya no se ofrece', !in_array('101', array_column(equipo_disponible('tracto', 1), 'numero'), true));
chk('caja 501 ya no se ofrece', !in_array('501', array_column(equipo_disponible('caja', 1), 'numero'), true));
[, $err] = viaje_validar($base + ['lugar_salida_id' => 1, 'caja_id' => $caja('501'), 'tracto_id' => $tracto('101')], $orl, null);
chk('no deja usar otra vez caja 501 y tracto 101', isset($err['caja_id']) && isset($err['tracto_id']));

// Desde México con saltado
$primeroMx = siguiente_en_fila(1, 2)['operador'];
fila_marcar_no_disponible((int)$primeroMx['id'], 'permiso', '', '', $orl);
$esperadoMx = siguiente_en_fila(1, 2)['operador']['nombre'];
[$val] = viaje_validar($base + ['lugar_salida_id' => 2, 'caja_id' => $caja('601'), 'tracto_id' => ''], $orl, null);
$v2 = viaje_crear($val, false, $orl);
$V2 = viaje_leer($v2);
chk("viaje 2 (sale de México) → $esperadoMx", $V2['operador'] === $esperadoMx);
$a = $pdo->query("SELECT * FROM bitacora_asignaciones WHERE viaje_id=$v2")->fetch();
chk('asignación registra al saltado (' . $a['saltados'] . ')', str_contains($a['saltados'], $primeroMx['nombre']));
chk('asignación registra a quién le tocaba (primero de toda la fila)', (int)$a['le_tocaba_id'] > 0);
chk('viaje 2 sin tracto (pendiente)', $V2['tracto_id'] === null);
viaje_asignar_tracto($v2, $tracto('201'), $orl);
chk('tracto asignado después', viaje_leer($v2)['tracto'] === '201');
fila_confirmar_regreso((int)$primeroMx['id'], $orl);

// Sin operador y asignarlo después
[$val] = viaje_validar($base + ['lugar_salida_id' => 1, 'caja_id' => $caja('502'), 'tracto_id' => ''], $orl, null);
$v3 = viaje_crear($val, true, $orl);
chk('viaje 3 sin operador', viaje_leer($v3)['operador_id'] === null);
$sig = siguiente_en_fila(1, 1)['operador']['nombre'];
$nom = viaje_asignar_operador($v3, $orl);
chk("asignar después toma al siguiente de la fila ($sig)", $nom === $sig);
falla('no asigna dos veces', fn() => viaje_asignar_operador($v3, $orl), 'ya tiene');

// Cancelar: regresa a su lugar
$posAntes = null;
$opV3 = (int)viaje_leer($v3)['operador_id'];
viaje_cancelar($v3, 'el cliente canceló', $orl);
$fila = fila_patio(1);
chk('cancelado: operador de vuelta en la fila', in_array($opV3, array_map('intval', array_column($fila, 'id')), true));
chk('cancelado: vuelve a ser el siguiente de León', (int)siguiente_en_fila(1, 1)['operador']['id'] === $opV3);
chk('cancelado: caja 502 libre otra vez', in_array('502', array_column(equipo_disponible('caja', 1), 'numero'), true));
falla('no se cancela dos veces', fn() => viaje_cancelar($v3, 'x', $orl), 'cancelado');
falla('cancelar sin motivo', fn() => viaje_cancelar($v1, '  ', $orl), 'motivo');

// Reprogramar conserva todo
$opV1 = viaje_leer($v1)['operador_id'];
viaje_reprogramar($v1, date('Y-m-d\T09:00', strtotime('+2 day')), '', 'el cliente cambió', $orl);
$V1 = viaje_leer($v1);
chk('reprogramado: nueva fecha', str_starts_with($V1['fecha_carga'], date('Y-m-d', strtotime('+2 day')) . ' 09:00'));
chk('reprogramado: conserva operador/tracto/caja', $V1['operador_id'] === $opV1 && $V1['tracto'] === '101' && $V1['caja'] === '501');
falla('reprogramar a pasado', fn() => viaje_reprogramar($v1, '2020-01-01T10:00', '', 'x', $orl), 'futuro');

// Corregir
[$val, $err] = viaje_validar(array_merge($base, ['destino' => 'soriana hermosillo', 'temperatura' => '', 'seco' => '1', 'caja_id' => $caja('501'), 'tracto_id' => $tracto('101'), 'llegada_estimada' => '']), $orl, $V1);
chk('corrección válida (seco, conserva su propia caja)', !$err);
viaje_corregir($v1, $val, $orl);
$V1 = viaje_leer($v1);
chk('corregido: destino y SECO', $V1['destino'] === 'SORIANA HERMOSILLO' && viaje_temp_texto($V1) === 'SECO');
chk('bitácora registra la corrección', (bool)$q("SELECT COUNT(*) FROM bitacora_viajes WHERE viaje_id=$v1 AND evento='corregido' AND detalle LIKE '%SORIANA%'"));

// Ya cargado: no se corrige/reprograma/cancela
$pdo->exec("UPDATE viajes SET fecha_carga = NOW() - INTERVAL 1 HOUR, llegada_estimada = NOW() - INTERVAL 10 MINUTE WHERE id=$v2");
$V2 = viaje_leer($v2);
chk('con la hora de carga pasada → en viaje', viaje_estado($V2) === 'en_viaje');
chk('llegada estimada pasada → atrasado (revisar GPS)', viaje_atrasado($V2));
falla('no se cancela ya cargado', fn() => viaje_cancelar($v2, 'x', $orl), 'hora de carga');
falla('no se reprograma ya cargado', fn() => viaje_reprogramar($v2, $manana, '', 'x', $orl), 'hora de carga');
viaje_llegada($v2, date('Y-m-d\TH:i', strtotime('+1 day')), $orl);
chk('llegada estimada se puede cambiar en viaje', !viaje_atrasado(viaje_leer($v2)));

// Validaciones
[, $err] = viaje_validar(['lugar_salida_id' => 1, 'fecha_carga' => '', 'cliente_id' => 0, 'lugar_carga' => '', 'destino' => '', 'lugar_reporte_id' => 0, 'temperatura' => '200', 'caja_id' => 0], $orl, null);
chk('validación detecta faltantes: ' . implode(',', array_keys($err)), count($err) >= 7);
[, $err] = viaje_validar($base + ['lugar_salida_id' => 3, 'caja_id' => $caja('701')], $orl, null);
chk('León no puede salir de Tijuana', isset($err['lugar_salida_id']));

// Permisos entre patios
falla('Araceli no puede cancelar viaje de León', fn() => viaje_cancelar($v1, 'x', $ara), 'otro patio');
chk('Tijuana ve los viajes de León que se reportan en Tijuana', count(viajes_por_llegar(2)) >= 1);

// Carrera: misma caja en dos viajes activos → la base lo impide
try {
    $pdo->beginTransaction();
    $pdo->exec("INSERT INTO viajes (patio_id,lugar_salida_id,fecha_carga,cliente_id,lugar_carga,destino,lugar_reporte_id,seco,caja_id,creado_por) VALUES (1,1,NOW(),$cli,'X','X',1,1," . $caja('501') . ",{$orl['id']})");
    $pdo->commit(); chk('la base impide la misma caja en dos viajes activos', false);
} catch (PDOException $e) { $pdo->rollBack(); chk('la base impide la misma caja en dos viajes activos', $e->getCode() === '23000'); }

// Mensaje y WhatsApp
$V1 = viaje_leer($v1);
$m = mensaje_operador($V1);
echo "  --- mensaje ---\n" . preg_replace('/^/m', '  | ', $m) . "\n";
chk('mensaje con tracto, caja y temperatura', str_contains($m, 'Tracto 101 · Caja 501 · *SECO*'));
$wa = enlace_whatsapp($V1);
chk('enlace wa.me con 52 + celular', (bool)preg_match('#^https://wa\.me/52\d{10}\?text=#', (string)$wa));
chk('texto del enlace = mensaje', rawurldecode(explode('text=', (string)$wa)[1]) === $m);

// Bitácora de viajes no se edita
try { $pdo->exec('DELETE FROM bitacora_asignaciones LIMIT 1'); chk('bitácora asignaciones no se borra', false); } catch (PDOException $e) { chk('bitácora asignaciones no se borra', true); }
try { $pdo->exec('UPDATE bitacora_viajes SET detalle="x" LIMIT 1'); chk('bitácora viajes no se edita', false); } catch (PDOException $e) { chk('bitácora viajes no se edita', true); }
echo "\nResultado: $ok bien, $mal mal\n";
