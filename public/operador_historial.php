<?php
// Historial (bitácora de la fila) de un operador. Sólo lectura.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/fila.php';

$u = requerir_login();
$id = (int)($_GET['id'] ?? 0);

$st = db()->prepare('SELECT o.id, o.nombre, l.nombre AS lugar FROM operadores o JOIN lugares l ON l.id = o.lugar_id WHERE o.id = ?');
$st->execute([$id]);
$op = $st->fetch();
if (!$op) {
    http_response_code(404);
    exit('Operador no encontrado.');
}

$st = db()->prepare(
    'SELECT b.fecha, b.evento, b.detalle, l.nombre AS lugar, us.nombre AS usuario
       FROM bitacora_fila b
       LEFT JOIN lugares l ON l.id = b.lugar_id
       LEFT JOIN usuarios us ON us.id = b.usuario_id
      WHERE b.operador_id = ?
      ORDER BY b.fecha DESC, b.id DESC'
);
$st->execute([$id]);
$eventos = $st->fetchAll();

$nombres = [
    'alta' => 'Alta', 'formado' => 'Se formó', 'no_disponible' => 'No disponible', 'cambio_fecha' => 'Cambio de fecha',
    'regreso_confirmado' => 'Se reportó', 'salio_a_viaje' => 'Salió a viaje', 'regreso_a_su_lugar' => 'Regresó a su lugar',
    'acomodo_inicial' => 'Acomodo inicial', 'baja' => 'Inactivado', 'reactivado' => 'Reactivado',
];

encabezado('Historial de ' . $op['nombre'], $u, 'fila');
?>
<div class="card mx-auto" style="max-width:900px">
  <div class="card-header d-flex justify-content-between">
    <span><i class="bi bi-clock-history"></i> Historial — <?= e($op['nombre']) ?> <small class="text-muted fw-normal">(<?= e($op['lugar']) ?>)</small></span>
    <a href="/fila.php" class="btn btn-sm btn-outline-secondary">Regresar a la fila</a>
  </div>
  <table class="table table-sm mb-0">
    <thead class="table-light"><tr><th>Fecha</th><th>Movimiento</th><th>Detalle</th><th>Lugar</th><th>Quién</th></tr></thead>
    <tbody>
    <?php foreach ($eventos as $ev): ?>
      <tr>
        <td class="num small text-nowrap"><?= e(date('d/m/Y H:i', strtotime($ev['fecha']))) ?></td>
        <td><?= e($nombres[$ev['evento']] ?? $ev['evento']) ?></td>
        <td><?= e($ev['detalle']) ?></td>
        <td><?= e($ev['lugar']) ?></td>
        <td><?= e($ev['usuario'] ?? 'Sistema') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <div class="card-footer small text-muted">La bitácora no se edita ni se borra.</div>
</div>
<?php pie();
