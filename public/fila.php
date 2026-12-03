<?php
// Fila de operadores del patio del usuario, con los movimientos permitidos.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/catalogos.php';
require_once __DIR__ . '/../app/fila.php';

$u = requerir_login();
$patioId = (int)$u['patio_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = (string)($_POST['accion'] ?? '');
    $opId = (int)($_POST['operador_id'] ?? 0);
    try {
        switch ($accion) {
            case 'no_disponible':
                fila_marcar_no_disponible($opId, (string)($_POST['motivo'] ?? ''), (string)($_POST['regreso'] ?? ''), (string)($_POST['nota'] ?? ''), $u);
                aviso('Marcado como no disponible. Conserva su lugar en la fila.');
                break;
            case 'confirmar':
                fila_confirmar_regreso($opId, $u);
                aviso('Listo: ya está disponible en su mismo lugar.');
                break;
            case 'cambiar_fecha':
                fila_cambiar_fecha($opId, (string)($_POST['regreso'] ?? ''), $u);
                aviso('Fecha de regreso cambiada.');
                break;
            default:
                throw new RuntimeException('Acción no válida.');
        }
    } catch (RuntimeException $ex) {
        aviso($ex->getMessage(), 'danger');
    }
    redirigir(($_POST['volver'] ?? '') === 'inicio' ? '/' : '/fila.php');
}

$fila = fila_patio($patioId);
$lugares = lugares_del_patio($patioId);
$siguientes = [];
foreach ($lugares as $lid => $lnom) {
    $siguientes[$lnom] = siguiente_en_fila($patioId, (int)$lid)['operador'];
}
$hoy = date('Y-m-d');

encabezado('Fila de operadores', $u, 'fila');
?>
<div class="row g-3 mb-3">
  <?php foreach ($siguientes as $lnom => $op): ?>
  <div class="col-6 col-lg-3">
    <div class="card border-success h-100"><div class="card-body py-2">
      <div class="small text-muted">Siguiente si sale de <b><?= e($lnom) ?></b></div>
      <div class="fw-bold"><?= $op ? e($op['nombre']) : '<span class="text-muted fw-normal">Nadie disponible</span>' ?></div>
    </div></div>
  </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-list-ol"></i> Fila de operadores — <?= e($u['patio']) ?> (<?= e(implode(' + ', $lugares)) ?>)</span>
    <?php if (acomodo_abierto($patioId)): ?>
    <a class="btn btn-sm btn-outline-warning" href="/fila_acomodo.php"><i class="bi bi-arrow-down-up"></i> Acomodo inicial</a>
    <?php endif; ?>
  </div>
  <div class="table-responsive">
  <table class="table align-middle mb-0">
    <thead class="table-light"><tr><th>#</th><th>Operador</th><th>Dónde está</th><th>Estado</th><th>Formado desde</th><th class="text-end">Acciones</th></tr></thead>
    <tbody>
    <?php if (!$fila): ?><tr><td colspan="6" class="text-center text-muted py-4">No hay operadores en la fila.</td></tr><?php endif; ?>
    <?php foreach ($fila as $f):
        $clase = $f['estado'] === 'disponible' ? '' : ($f['por_confirmar'] ? 'table-warning' : 'table-light text-muted');
        $badge = $f['estado'] === 'disponible' ? 'text-bg-success' : ($f['por_confirmar'] ? 'text-bg-warning' : 'text-bg-secondary'); ?>
      <tr class="<?= $clase ?>">
        <td class="num"><?= e($f['posicion']) ?></td>
        <td><a href="/operador_historial.php?id=<?= e($f['id']) ?>" class="text-reset"><?= e($f['nombre']) ?></a>
          <?php if ($f['nota_no_disp']): ?><div class="small text-muted"><?= e($f['nota_no_disp']) ?></div><?php endif; ?></td>
        <td><?= e($f['lugar']) ?></td>
        <td><span class="badge <?= $badge ?>"><?= e(fila_estado_texto($f)) ?></span>
          <?php if ($f['estado'] !== 'disponible'): ?><small class="text-muted">se salta</small><?php endif; ?></td>
        <td class="num small"><?= e(date('d/m/Y H:i', strtotime($f['formado_en']))) ?></td>
        <td class="text-end text-nowrap">
          <?php if ($f['estado'] === 'disponible'): ?>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mNoDisp"
                    data-id="<?= e($f['id']) ?>" data-nombre="<?= e($f['nombre']) ?>">No disponible</button>
          <?php else: ?>
            <form method="post" class="d-inline">
              <?= csrf_campo() ?><input type="hidden" name="accion" value="confirmar"><input type="hidden" name="operador_id" value="<?= e($f['id']) ?>">
              <button class="btn btn-sm btn-<?= $f['por_confirmar'] ? '' : 'outline-' ?>success"><i class="bi bi-check2"></i> Ya se reportó</button>
            </form>
            <button class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mFecha"
                    data-id="<?= e($f['id']) ?>" data-nombre="<?= e($f['nombre']) ?>" data-fecha="<?= e($f['regreso_fecha']) ?>">Cambiar fecha</button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="card-footer small text-muted">
    Los que van en viaje no aparecen aquí; al liberar su viaje se forman al final. Los no disponibles conservan su lugar y se saltan.
  </div>
</div>

<!-- No disponible -->
<div class="modal fade" id="mNoDisp" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="no_disponible"><input type="hidden" name="operador_id">
  <div class="modal-header"><h5 class="modal-title">No disponible — <span data-nombre></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-3"><label class="form-label">Motivo</label>
      <select class="form-select" name="motivo" required>
        <option value="">— Escoge —</option>
        <?php foreach (MOTIVOS_NO_DISP as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t) ?></option><?php endforeach; ?>
      </select></div>
    <div class="mb-3"><label class="form-label">Regresa el</label>
      <input type="date" class="form-control" name="regreso" min="<?= e($hoy) ?>">
      <div class="form-text">Déjalo vacío si no se sabe; queda no disponible hasta que des "Ya se reportó".</div></div>
    <div class="mb-1"><label class="form-label">Nota (opcional)</label><input class="form-control" name="nota" maxlength="200"></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>

<!-- Cambiar fecha -->
<div class="modal fade" id="mFecha" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="cambiar_fecha"><input type="hidden" name="operador_id">
  <div class="modal-header"><h5 class="modal-title">Cambiar fecha de regreso — <span data-nombre></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <label class="form-label">Regresa el</label>
    <input type="date" class="form-control" name="regreso" min="<?= e($hoy) ?>">
    <div class="form-text">Vacío = sin fecha.</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>

<script>
document.querySelectorAll('#mNoDisp, #mFecha').forEach(function (m) {
  m.addEventListener('show.bs.modal', function (ev) {
    var b = ev.relatedTarget;
    m.querySelector('[name=operador_id]').value = b.dataset.id;
    m.querySelector('[data-nombre]').textContent = b.dataset.nombre;
    var f = m.querySelector('[name=regreso]');
    if (f) { f.value = b.dataset.fecha || ''; }
  });
});
</script>
<?php pie();
