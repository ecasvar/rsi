<?php
// Taller (único, en León) y cajas "En USA".
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/fallas.php';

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
            case 'falla_reportar':
                $tipo = (string)($_POST['tipo'] ?? '');
                if (!in_array($tipo, ['tracto', 'caja'], true)) {
                    throw new RuntimeException('Escoge tracto o caja.');
                }
                $equipoId = (int)($_POST[$tipo . '_id'] ?? 0);
                $libres = array_map('intval', array_column(equipo_disponible($tipo, null), 'id'));
                if (!in_array($equipoId, $libres, true)) {
                    throw new RuntimeException('Escoge un ' . $tipo . ' que no esté en viaje ni en taller (si va en viaje, repórtala desde el viaje).');
                }
                $nivel = (string)($_POST['nivel'] ?? '');
                falla_reportar($tipo, $equipoId, $nivel, (string)($_POST['descripcion'] ?? ''), null, $u);
                aviso('Falla reportada' . ($nivel === 'alta' ? ': queda NO APTA y no se puede escoger para viajes.' : '.'));
                break;
            case 'falla_arreglada':
                falla_arreglada((int)($_POST['falla_id'] ?? 0), (string)($_POST['nota'] ?? ''), $u);
                aviso('Falla marcada como arreglada.');
                break;
            case 'falla_no_apta':
                falla_no_apta((int)($_POST['falla_id'] ?? 0), (string)($_POST['nota'] ?? ''), $u);
                aviso('Marcada NO APTA: no se puede escoger para viajes hasta que se arregle.', 'warning');
                break;
            case 'falla_taller':
                falla_a_taller((int)($_POST['falla_id'] ?? 0), $u);
                aviso('Entró a taller (León).');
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

$fallas = fallas_abiertas();
$abiertos = taller_abiertos();
$usa = cajas_en_usa();
$tractosLibres = equipo_disponible('tracto', null);
$cajasLibres = equipo_disponible('caja', null);

encabezado('Taller y cajas en USA', $u, 'taller');
?>
<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3 <?= $fallas ? 'border-warning' : '' ?>" id="fallas">
      <div class="card-header"><span class="badge text-bg-warning me-2"><?= count($fallas) ?></span> Fallas por revisar <small class="text-muted fw-normal">— las que le tocan a tu patio van resaltadas</small></div>
      <?php if (!$fallas): ?><div class="card-body text-muted text-center py-3">No hay fallas abiertas.</div><?php endif; ?>
      <ul class="list-group list-group-flush">
      <?php foreach ($fallas as $f): $mia = (int)$f['patio_revisa_id'] === (int)$u['patio_id']; ?>
        <li class="list-group-item <?= $mia ? 'list-group-item-warning' : '' ?>">
          <div class="d-flex flex-wrap justify-content-between gap-2">
            <div>
              <span class="badge <?= e(NIVELES_FALLA[$f['nivel']][2]) ?>"><?= e(NIVELES_FALLA[$f['nivel']][0]) ?></span>
              <b><?= e(falla_texto_corto($f['tipo'], (string)$f['numero'])) ?></b>: <?= e($f['descripcion']) ?>
              <?php if ($f['estado'] === 'no_apta'): ?><span class="badge text-bg-danger">NO APTO</span><?php endif; ?>
              <div class="small text-muted">
                <?= $f['viaje_activo_id'] ? 'Va en viaje <a href="/viaje.php?id=' . e($f['viaje_activo_id']) . '">' . e(viaje_folio(['id' => $f['viaje_activo_id']])) . '</a>' : 'Está en ' . e($f['lugar_equipo']) ?>
                · la revisa <b><?= e($f['patio_revisa']) ?></b> · reportó <?= e($f['reporto']) ?> <?= e(date('d/m H:i', strtotime($f['reportada_en']))) ?>
              </div>
            </div>
          </div>
          <form method="post" class="d-flex flex-wrap gap-1 mt-2"><?= csrf_campo() ?>
            <input type="hidden" name="falla_id" value="<?= e($f['id']) ?>">
            <input class="form-control form-control-sm" style="max-width:260px" name="nota" maxlength="300" placeholder="Qué se hizo (ej. se cambió el foco)">
            <button class="btn btn-sm btn-success" name="accion" value="falla_arreglada">Arreglada</button>
            <?php if ($f['estado'] === 'abierta'): ?><button class="btn btn-sm btn-outline-danger" name="accion" value="falla_no_apta">No apta</button><?php endif; ?>
            <?php if (!$f['viaje_activo_id']): ?><button class="btn btn-sm btn-outline-secondary" name="accion" value="falla_taller">Mandar a taller León</button><?php endif; ?>
          </form>
        </li>
      <?php endforeach; ?>
      </ul>
    </div>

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
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-exclamation-octagon"></i> Reportar falla <small class="text-muted fw-normal">— unidad parada (si va en viaje, desde el viaje)</small></div>
      <div class="card-body">
        <form method="post" class="row g-2"><?= csrf_campo() ?><input type="hidden" name="accion" value="falla_reportar">
          <div class="col-12">
            <div class="btn-group w-100" role="group">
              <input type="radio" class="btn-check" name="tipo" id="fTr" value="tracto" checked onchange="cambiaTipoF()"><label class="btn btn-outline-primary" for="fTr">Tracto</label>
              <input type="radio" class="btn-check" name="tipo" id="fCj" value="caja" onchange="cambiaTipoF()"><label class="btn btn-outline-primary" for="fCj">Caja</label>
            </div></div>
          <div class="col-12" id="fSelTracto"><select class="form-select" name="tracto_id"><option value="">Tracto…</option>
            <?php foreach ($tractosLibres as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['numero']) ?> — <?= e($t['lugar'] . equipo_aviso_falla($t)) ?></option><?php endforeach; ?></select></div>
          <div class="col-12 d-none" id="fSelCaja"><select class="form-select" name="caja_id"><option value="">Caja…</option>
            <?php foreach ($cajasLibres as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['numero']) ?> — <?= e($c['lugar'] . equipo_aviso_falla($c)) ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><input class="form-control" name="descripcion" maxlength="300" placeholder="Qué tiene (ej. espejo roto)" required></div>
          <div class="col-12">
            <?php foreach (NIVELES_FALLA as $k => [$nom, $que, $cls]): ?>
            <div class="form-check"><input class="form-check-input" type="radio" name="nivel" value="<?= e($k) ?>" id="tn_<?= e($k) ?>" required>
              <label class="form-check-label small" for="tn_<?= e($k) ?>"><span class="badge <?= e($cls) ?>"><?= e($nom) ?></span> <?= e(['baja' => $que, 'media' => 'se sigue usando; la revisa el patio donde está', 'alta' => 'NO APTA: no se puede escoger hasta que se arregle'][$k]) ?> <span class="text-muted">(<?= e(EJEMPLOS_FALLA[$k]) ?>)</span></label></div>
            <?php endforeach; ?>
          </div>
          <div class="col-12"><button class="btn btn-outline-danger w-100">Reportar falla</button></div>
        </form>
      </div>
    </div>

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
            <?php foreach ($tractosLibres as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['numero']) ?> — <?= e($t['lugar'] . equipo_aviso_falla($t)) ?></option><?php endforeach; ?></select></div>
          <div class="col-12 d-none" id="selCaja"><select class="form-select" name="caja_id"><option value="">Caja…</option>
            <?php foreach ($cajasLibres as $c): ?><option value="<?= e($c['id']) ?>"><?= e($c['numero']) ?> — <?= e($c['lugar'] . equipo_aviso_falla($c)) ?></option><?php endforeach; ?></select></div>
          <div class="col-12"><input class="form-control" name="motivo" maxlength="300" placeholder="Motivo (ej. falla de frenos)" required></div>
          <div class="col-12"><button class="btn btn-danger w-100">Mandar a taller</button></div>
          <div class="form-text">Sólo equipo que no va en viaje. Si va en viaje, usa el cambio a medio viaje.</div>
        </form>
      </div>
    </div>
  </div>
</div>
<script>
function cambiaTipoF() {
  var tr = document.getElementById('fTr').checked;
  document.getElementById('fSelTracto').classList.toggle('d-none', !tr);
  document.getElementById('fSelCaja').classList.toggle('d-none', tr);
}
function cambiaTipo() {
  var tr = document.getElementById('tTr').checked;
  document.getElementById('selTracto').classList.toggle('d-none', !tr);
  document.getElementById('selCaja').classList.toggle('d-none', tr);
}
</script>
<?php pie();
