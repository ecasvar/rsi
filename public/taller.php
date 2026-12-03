<?php
// Taller (único, en León) y cajas "En USA".
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/medio_viaje.php';

$u = requerir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    try {
        switch ((string)($_POST['accion'] ?? '')) {
            case 'meter':
                $tipo = (string)($_POST['tipo'] ?? '');
                if (!in_array($tipo, ['tracto', 'caja'], true)) {
                    throw new RuntimeException('Escoge tracto o caja.');
                }
                $equipoId = (int)($_POST[$tipo . '_id'] ?? 0);
                $libres = array_map('intval', array_column(equipo_disponible($tipo, null), 'id'));
                if (!in_array($equipoId, $libres, true)) {
                    throw new RuntimeException('Escoge un ' . $tipo . ' que no esté en viaje ni en taller.');
                }
                en_transaccion(fn() => taller_meter($tipo, $equipoId, (string)($_POST['motivo'] ?? ''), null, $u));
                aviso(ucfirst($tipo) . ' enviado a taller.');
                break;
            case 'sacar':
                taller_sacar((int)($_POST['taller_id'] ?? 0), (string)($_POST['nota'] ?? ''), $u);
                aviso('Salió de taller: queda disponible en León.');
                break;
            case 'regreso_vacia':
                caja_regreso_vacia((int)($_POST['caja_id'] ?? 0), $u);
                aviso('La caja regresó vacía: disponible en Tijuana.');
                break;
            default:
                throw new RuntimeException('Acción no válida.');
        }
    } catch (RuntimeException $ex) {
        aviso($ex->getMessage(), 'danger');
    }
    redirigir('/taller.php');
}

$abiertos = taller_abiertos();
$usa = cajas_en_usa();
$tractosLibres = equipo_disponible('tracto', null);
$cajasLibres = equipo_disponible('caja', null);

encabezado('Taller y cajas en USA', $u, 'taller');
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3">
      <div class="card-header"><span class="badge e-taller me-2"><?= count($abiertos) ?></span> En taller (León)</div>
      <table class="table align-middle mb-0">
        <thead class="table-light"><tr><th>Equipo</th><th>Motivo</th><th>Desde</th><th></th></tr></thead>
        <tbody>
        <?php if (!$abiertos): ?><tr><td colspan="4" class="text-muted text-center py-3">No hay unidades en taller.</td></tr><?php endif; ?>
        <?php foreach ($abiertos as $t): ?>
          <tr>
            <td><b><?= e(ucfirst($t['tipo'])) ?> <?= e($t['numero']) ?></b></td>
            <td><?= e($t['motivo']) ?></td>
            <td class="small num"><?= e(date('d/m/Y H:i', strtotime($t['entrada']))) ?><div class="text-muted"><?= e($t['usuario']) ?></div></td>
            <td class="text-end">
              <form method="post" class="d-flex gap-1"><?= csrf_campo() ?>
                <input type="hidden" name="accion" value="sacar"><input type="hidden" name="taller_id" value="<?= e($t['id']) ?>">
                <input class="form-control form-control-sm" name="nota" placeholder="Nota (opcional)" maxlength="300">
                <button class="btn btn-sm btn-success text-nowrap">Sacar de taller</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span class="badge text-bg-info me-2"><?= count($usa) ?></span> Cajas en USA <small class="text-muted fw-normal">— se dejaron en Tijuana y siguieron a USA</small></div>
      <table class="table align-middle mb-0">
        <?php if (!$usa): ?><tr><td class="text-muted text-center py-3">No hay cajas en USA.</td></tr><?php endif; ?>
        <?php foreach ($usa as $c): ?>
        <tr><td><b>Caja <?= e($c['numero']) ?></b> <small class="text-muted">— al regresar cargada, Tijuana la escoge en su viaje al sur</small></td>
          <td class="text-end">
            <?php if ((int)$u['patio_id'] === 2): ?>
            <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="regreso_vacia"><input type="hidden" name="caja_id" value="<?= e($c['id']) ?>">
              <button class="btn btn-sm btn-outline-primary">Regresó vacía</button></form>
            <?php endif; ?>
          </td></tr>
        <?php endforeach; ?>
      </table>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card">
      <div class="card-header"><i class="bi bi-tools"></i> Mandar a taller</div>
      <div class="card-body">
        <form method="post" class="row g-2"><?= csrf_campo() ?><input type="hidden" name="accion" value="meter">
          <div class="col-12">
            <div class="btn-group w-100" role="group">
              <input type="radio" class="btn-check" name="tipo" id="tTr" value="tracto" checked onchange="cambiaTipo()"><label class="btn btn-outline-primary" for="tTr">Tracto</label>
              <input type="radio" class="btn-check" name="tipo" id="tCj" value="caja" onchange="cambiaTipo()"><label class="btn btn-outline-primary" for="tCj">Caja</label>
            </div></div>
          <div class="col-12" id="selTracto"><select class="form-select" name="tracto_id"><option value="">Tracto…</option>
            <?php foreach ($tractosLibres as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['numero']) ?> — <?= e($t['lugar']) ?></option><?php endforeach; ?></select></div>
          <div class="col-12 d-none" id="selCaja"><select class="form-select" name="caja_id"><option value="">Caja…</option>
            <?php foreach ($cajasLibres as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['numero']) ?> — <?= e($c['lugar']) ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><input class="form-control" name="motivo" maxlength="300" placeholder="Motivo (ej. falla de frenos)" required></div>
          <div class="col-12"><button class="btn btn-danger w-100">Mandar a taller</button></div>
          <div class="form-text">Sólo equipo que no va en viaje. Si va en viaje, usa el cambio a medio viaje.</div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
function cambiaTipo() {
  var tr = document.getElementById('tTr').checked;
  document.getElementById('selTracto').classList.toggle('d-none', !tr);
  document.getElementById('selCaja').classList.toggle('d-none', tr);
}
</script>
<?php pie();
