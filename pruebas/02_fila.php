<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
if (PHP_SAPI !== 'cli' || empty($CONFIG['modo_pruebas'])) { exit("Sólo en la base de pruebas.
"); }
require_once __DIR__ . '/../app/fila.php';
$ok = 0; $mal = 0;
function chk(string $txt, bool $c) { global $ok, $mal; echo ($c ? "  OK  " : "  MAL ") . "$txt\n"; $c ? $ok++ : $mal++; }
$pdo = db();
$orl = $pdo->query("SELECT u.*, p.nombre patio FROM usuarios u JOIN patios p ON p.id=u.patio_id WHERE usuario='orlando'")->fetch();
$ara = $pdo->query("SELECT u.*, p.nombre patio FROM usuarios u JOIN patios p ON p.id=u.patio_id WHERE usuario='araceli'")->fetch();
$id = fn($n) => (int)$pdo->query("SELECT id FROM operadores WHERE nombre LIKE '$n%'")->fetchColumn();
$nombres = fn($fila) => array_map(fn($f) => explode(' ', $f['nombre'])[0], $fila);

$fila = fila_patio(1);
echo "  Fila León: " . implode(', ', array_map(fn($f) => explode(' ', $f['nombre'])[0] . '(' . $f['lugar'] . ')', $fila)) . "\n";
chk('fila León tiene 8 (León+México)', count($fila) === 8);
chk('siguiente León = Pedro', siguiente_en_fila(1, 1)['operador']['nombre'] === 'PEDRO LOPEZ RAMOS');
chk('siguiente México = Raúl', siguiente_en_fila(1, 2)['operador']['nombre'] === 'RAUL MENDOZA CRUZ');

// Vacaciones a Pedro (primero): se salta y conserva su lugar
$manana = date('Y-m-d', strtotime('+1 day'));
fila_marcar_no_disponible($id('PEDRO'), 'vacaciones', $manana, 'prueba', $orl);
$s = siguiente_en_fila(1, 1);
chk('con Pedro de vacaciones, siguiente León = Luis', $s['operador']['nombre'] === 'LUIS GOMEZ ORTA');
chk('Pedro aparece como saltado', ($s['saltados'][0]['nombre'] ?? '') === 'PEDRO LOPEZ RAMOS');
chk('Pedro sigue en lugar 1', fila_patio(1)[0]['nombre'] === 'PEDRO LOPEZ RAMOS');
chk('Pedro no está "por confirmar" (regresa mañana)', fila_patio(1)[0]['por_confirmar'] === false);

// Llega su fecha: simulamos cambiando la fecha directo a hoy
$pdo->prepare('UPDATE operadores SET regreso_fecha = CURDATE() WHERE id = ?')->execute([$id('PEDRO')]);
chk('el día de regreso aparece "por confirmar"', fila_patio(1)[0]['por_confirmar'] === true);
chk('por confirmar todavía se salta', siguiente_en_fila(1, 1)['operador']['nombre'] === 'LUIS GOMEZ ORTA');
fila_confirmar_regreso($id('PEDRO'), $orl);
chk('ya se reportó: vuelve a ser el siguiente en su mismo lugar', siguiente_en_fila(1, 1)['operador']['nombre'] === 'PEDRO LOPEZ RAMOS');

// Sin fecha
fila_marcar_no_disponible($id('LUIS'), 'enfermedad', '', '', $orl);
chk('no disponible sin fecha nunca pasa a por confirmar', fila_patio(1)[1]['por_confirmar'] === false);
fila_cambiar_fecha($id('LUIS'), $manana, $orl);
chk('cambiar fecha guarda la nueva', $pdo->query("SELECT regreso_fecha FROM operadores WHERE id=" . $id('LUIS'))->fetchColumn() === $manana);
fila_confirmar_regreso($id('LUIS'), $orl);

// Validaciones
try { fila_marcar_no_disponible($id('DANIEL'), 'vacaciones', '2020-01-01', '', $orl); chk('fecha pasada rechazada', false); } catch (RuntimeException $e) { chk('fecha pasada rechazada', true); }
try { fila_marcar_no_disponible($id('DANIEL'), 'xx', '', '', $orl); chk('motivo inválido rechazado', false); } catch (RuntimeException $e) { chk('motivo inválido rechazado', true); }
try { fila_marcar_no_disponible($id('MARTIN'), 'permiso', '', '', $orl); chk('León no puede mover operador de Tijuana', false); } catch (RuntimeException $e) { chk('León no puede mover operador de Tijuana', true); }

// Viaje (para fase 3): sacar, cancelar = regresa a su lugar; liberar = al final
$pdo->beginTransaction();
$antes = fila_sacar_a_viaje($id('PEDRO'), 'prueba viaje', (int)$orl['id']);
$pdo->commit();
chk('al salir a viaje ya no está en la fila', !in_array('PEDRO', $nombres(fila_patio(1)), true));
chk('el siguiente León ahora es Luis', siguiente_en_fila(1, 1)['operador']['nombre'] === 'LUIS GOMEZ ORTA');
$pdo->beginTransaction(); fila_regresar_a_su_lugar($id('PEDRO'), $antes, 'prueba cancelar', (int)$orl['id']); $pdo->commit();
chk('cancelar: Pedro regresa al lugar 1', fila_patio(1)[0]['nombre'] === 'PEDRO LOPEZ RAMOS');
$pdo->beginTransaction(); fila_sacar_a_viaje($id('PEDRO'), 'prueba viaje 2', (int)$orl['id']); fila_formar_al_final($id('PEDRO'), 3, 'prueba liberar en Tijuana', (int)$orl['id']); $pdo->commit();
$ft = fila_patio(2);
chk('liberar en Tijuana: Pedro se forma al final de la fila de Tijuana', end($ft)['nombre'] === 'PEDRO LOPEZ RAMOS');
chk('y ya no está en la fila de León', !in_array('PEDRO', $nombres(fila_patio(1)), true));
// regresarlo a León al final para dejar datos limpios
$pdo->beginTransaction(); fila_sacar_a_viaje($id('PEDRO'), 'regreso de prueba', null); fila_formar_al_final($id('PEDRO'), 1, 'regreso de prueba', null); $pdo->commit();

// Acomodo inicial
$f = array_column(fila_patio(1), 'id');
$nuevo = array_reverse($f);
acomodo_guardar($nuevo, $orl);
chk('acomodo invierte la fila', array_column(fila_patio(1), 'id') === $nuevo);
acomodo_guardar($f, $orl);
acomodo_cerrar($orl);
try { acomodo_guardar($f, $orl); chk('acomodo cerrado ya no deja mover', false); } catch (RuntimeException $e) { chk('acomodo cerrado ya no deja mover', true); }
chk('acomodo de Tijuana sigue abierto', acomodo_abierto(2));
$pdo->exec("DELETE FROM parametros WHERE clave='acomodo_cerrado_patio_1'"); // reabrir para que el usuario lo pruebe

// Bitácora no se edita ni se borra
try { $pdo->exec('UPDATE bitacora_fila SET detalle = "x" LIMIT 1'); chk('bitácora no se edita', false); } catch (PDOException $e) { chk('bitácora no se edita (' . $e->errorInfo[2] . ')', true); }
try { $pdo->exec('DELETE FROM bitacora_fila LIMIT 1'); chk('bitácora no se borra', false); } catch (PDOException $e) { chk('bitácora no se borra (' . $e->errorInfo[2] . ')', true); }
chk('bitácora tiene registros de Pedro', (int)$pdo->query('SELECT COUNT(*) FROM bitacora_fila WHERE operador_id=' . $id('PEDRO'))->fetchColumn() >= 8);

echo "\nResultado: $ok bien, $mal mal\n";
