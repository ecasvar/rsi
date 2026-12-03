<?php
// Acomodo inicial de la fila: sólo antes de cerrarlo (y antes del primer viaje). Queda en bitácora.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/fila.php';

$u = requerir_login();
$patioId = (int)$u['patio_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    try {
        if (($_POST['accion'] ?? '') === 'cerrar') {
            acomodo_cerrar($u);
            aviso('Acomodo inicial cerrado. A partir de ahora la fila sólo cambia con los viajes.');
            redirigir('/fila.php');
        }
        // Posiciones capturadas: operador_id => número. Se ordena por número; empates conservan el orden actual.
        $pos = $_POST['pos'] ?? [];
        if (!is_array($pos)) {
            throw new RuntimeException('Datos no válidos.');
        }
        $orden = [];
        $i = 0;
        foreach ($pos as $id => $n) {
            $orden[] = ['id' => (int)$id, 'n' => (float)$n, 'i' => $i++];
        }
        usort($orden, fn($a, $b) => [$a['n'], $a['i']] <=> [$b['n'], $b['i']]);
        acomodo_guardar(array_column($orden, 'id'), $u);
        aviso('Fila acomodada.');
    } catch (RuntimeException $ex) {
        aviso($ex->getMessage(), 'danger');
    }
    redirigir('/fila_acomodo.php');
}

if (!acomodo_abierto($patioId)) {
    aviso('El acomodo inicial ya está cerrado.', 'warning');
    redirigir('/fila.php');
}
$fila = fila_patio($patioId);

encabezado('Acomodo inicial de la fila', $u, 'fila');
?>
<div class="card mx-auto" style="max-width:760px">
  <div class="card-header"><i class="bi bi-arrow-down-up"></i> Acomodo inicial — <?= e($u['patio']) ?></div>
  <div class="card-body">
    <div class="alert alert-warning small">
      Úsalo <b>sólo el día que arrancan con el sistema</b>, para dejar la fila igual que el Excel de ese día.
      Cambia el número de lugar y guarda. Todo queda en la bitácora. Al terminar, da <b>"Cerrar acomodo"</b>:
      después la fila ya no se puede mover a mano.
    </div>
    <form method="post">
      <?= csrf_campo() ?>
      <table class="table table-sm align-middle">
        <thead><tr><th style="width:110px">Lugar</th><th>Operador</th><th>Dónde está</th><th>Estado</th></tr></thead>
        <tbody>
        <?php foreach ($fila as $f): ?>
          <tr>
            <td><input type="number" class="form-control form-control-sm" name="pos[<?= e($f['id']) ?>]" value="<?= e($f['posicion']) ?>" min="1" step="1"></td>
            <td><?= e($f['nombre']) ?></td>
            <td><?= e($f['lugar']) ?></td>
            <td class="small"><?= e(fila_estado_texto($f)) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div class="d-flex justify-content-between">
        <a class="btn btn-outline-secondary" href="/fila.php">Regresar</a>
        <button class="btn btn-primary">Guardar orden</button>
      </div>
    </form>
  </div>
  <div class="card-footer text-end">
    <form method="post" onsubmit="return confirm('¿Cerrar el acomodo inicial? Ya no se podrá mover la fila a mano.');">
      <?= csrf_campo() ?><input type="hidden" name="accion" value="cerrar">
      <button class="btn btn-outline-danger btn-sm"><i class="bi bi-lock"></i> Cerrar acomodo</button>
    </form>
  </div>
</div>
<?php pie();
