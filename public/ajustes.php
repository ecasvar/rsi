<?php
// Ajustes del sysadmin: fila, tractos y cajas, viajes que ya van en camino. ?t=fila|tractos|cajas|viaje
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/ajustes.php';

$u = requerir_sysadmin();
$tab = (string)($_GET['t'] ?? 'fila');
if (!in_array($tab, ['fila', 'tractos', 'cajas', 'viaje'], true)) {
    $tab = 'fila';
}
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $accion = (string)($_POST['accion'] ?? '');
    if ($accion === 'patio') {
        $pid = (int)($_POST['patio_id'] ?? 0);
        if (in_array($pid, [PATIO_LEON, PATIO_TIJUANA], true)) {
            $_SESSION['patio_trabajo'] = $pid;
        }
        $volver = (string)($_POST['volver'] ?? '/');
        // Sólo rutas de este mismo sitio.
        redirigir(preg_match('~^/(?!/)~', $volver) ? $volver : '/');
    }
    try {
        switch ($accion) {
            case 'operador':
                ajuste_operador((int)($_POST['id'] ?? 0), (int)($_POST['lugar_id'] ?? 0), (string)($_POST['libre_desde'] ?? ''),
                    (string)($_POST['estado'] ?? ''), (string)($_POST['motivo'] ?? ''), $u);
                aviso('Operador ajustado.');
                break;
            case 'equipo':
                ajuste_equipo((string)($_POST['tipo'] ?? ''), (int)($_POST['id'] ?? 0), (int)($_POST['lugar_id'] ?? 0),
                    !empty($_POST['en_usa']), !empty($_POST['taller']), $u);
                aviso(ucfirst((string)$_POST['tipo']) . ' ajustado.');
                break;
            case 'viaje':
                [$nuevo, $errores] = viaje_en_camino_crear($_POST, $u);
                if ($nuevo) {
                    aviso('Viaje ' . viaje_folio(['id' => $nuevo]) . ' capturado.');
                    redirigir('/viaje.php?id=' . $nuevo);
                }
                break;
            default:
                throw new RuntimeException('Acción no válida.');
        }
        if ($accion !== 'viaje') {
            redirigir('/ajustes.php?t=' . urlencode($tab));
        }
    } catch (RuntimeException $ex) {
        aviso($ex->getMessage(), 'danger');
        redirigir('/ajustes.php?t=' . urlencode($tab));
    }
}

$patioId = (int)$u['patio_id'];
$lugares = lugares_todos();
$fh = fn($x) => $x ? date('Y-m-d\TH:i:s', strtotime((string)$x)) : '';

encabezado('Ajustes', $u, 'ajustes');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h1 class="h4 mb-0"><i class="bi bi-shield-lock"></i> Ajustes — <?= e($u['patio']) ?></h1>
  <small class="text-muted">Sin motivo: en la bitácora queda "sysadmin". Para ver el otro patio, cámbialo arriba.</small>
</div>
<ul class="nav nav-tabs mb-3">
  <?php foreach (['fila' => 'Fila de operadores', 'tractos' => 'Tractos', 'cajas' => 'Cajas', 'viaje' => 'Viaje en camino'] as $k => $t): ?>
  <li class="nav-item"><a class="nav-link <?= $tab === $k ? 'active' : '' ?>" href="/ajustes.php?t=<?= e($k) ?>"><?= e($t) ?></a></li>
  <?php endforeach; ?>
</ul>

<?php if ($tab === 'fila'): ?>
<div class="card">
  <div class="card-header">Fila de <?= e($u['patio']) ?> <small class="text-muted fw-normal">— se ordena por "libre desde": pon una hora más temprana para subirlo. Los que van en viaje se cambian desde el viaje.</small></div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead class="table-light"><tr><th>#</th><th>Operador</th><th>Lugar</th><th>Libre desde</th><th>Estado</th><th></th></tr></thead>
    <tbody>
    <?php foreach (ajustes_operadores($patioId) as $o): $fid = 'o' . $o['id']; ?>
      <tr>
        <td class="num"><?= e($o['posicion']) ?></td>
        <td><b><?= e($o['nombre']) ?></b></td>
        <td><select form="<?= e($fid) ?>" name="lugar_id" class="form-select form-select-sm">
          <?php foreach ($lugares as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= (int)$o['lugar_id'] === (int)$lid ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?></select></td>
        <td><input form="<?= e($fid) ?>" type="datetime-local" step="1" name="libre_desde" class="form-control form-control-sm" value="<?= e($fh($o['formado_en'])) ?>" required></td>
        <td class="d-flex gap-1">
          <select form="<?= e($fid) ?>" name="estado" class="form-select form-select-sm">
            <option value="disponible" <?= $o['estado'] === 'disponible' ? 'selected' : '' ?>>Disponible</option>
            <option value="no_disponible" <?= $o['estado'] === 'no_disponible' ? 'selected' : '' ?>>No disponible</option>
          </select>
          <select form="<?= e($fid) ?>" name="motivo" class="form-select form-select-sm">
            <option value="">(sin motivo)</option>
            <?php foreach (MOTIVOS_NO_DISP as $k => $t): ?><option value="<?= e($k) ?>" <?= $o['motivo_no_disp'] === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
          </select>
        </td>
        <td><form method="post" id="<?= e($fid) ?>"><?= csrf_campo() ?><input type="hidden" name="accion" value="operador"><input type="hidden" name="id" value="<?= e($o['id']) ?>">
          <button class="btn btn-sm btn-primary">Guardar</button></form></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<?php elseif ($tab === 'tractos' || $tab === 'cajas'): $tipo = $tab === 'tractos' ? 'tracto' : 'caja'; ?>
<div class="card">
  <div class="card-header"><?= e(ucfirst($tab)) ?> de <?= e($u['patio']) ?> <small class="text-muted fw-normal">— si va en viaje, se cambia desde el viaje. Taller sin motivo (queda en León).</small></div>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead class="table-light"><tr><th>Número</th><th>Ahora</th><th>Lugar</th><th>Taller</th><?php if ($tipo === 'caja'): ?><th>En USA</th><?php endif; ?><th></th></tr></thead>
    <tbody>
    <?php foreach (ajustes_equipo($tipo, $patioId) as $q): $fid = 'e' . $q['id']; $enViaje = $q['viaje_id'] !== null; ?>
      <tr class="<?= $enViaje ? 'table-light' : '' ?>">
        <td class="num"><b><?= e($q['numero']) ?></b></td>
        <td class="small">
          <?php if ($enViaje): ?><a href="/viaje.php?id=<?= e($q['viaje_id']) ?>">En viaje <?= e(viaje_folio(['id' => $q['viaje_id']])) ?></a>
          <?php elseif ($q['taller_id']): ?><span class="badge e-taller">Taller</span>
          <?php elseif ($q['en_usa']): ?><span class="badge text-bg-info">En USA</span>
          <?php else: ?>Libre en <?= e($q['lugar']) ?><?php endif; ?>
          <?php if ($q['no_apta']): ?><span class="badge text-bg-danger">NO APTO</span><?php endif; ?>
        </td>
        <?php if ($enViaje): ?>
          <td colspan="<?= $tipo === 'caja' ? 4 : 3 ?>" class="text-muted small"><?= e($q['lugar']) ?> · se cambia desde el viaje</td>
        <?php else: ?>
        <td><select form="<?= e($fid) ?>" name="lugar_id" class="form-select form-select-sm">
          <?php foreach ($lugares as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= (int)$q['lugar_id'] === (int)$lid ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?></select></td>
        <td><input form="<?= e($fid) ?>" class="form-check-input" type="checkbox" name="taller" value="1" <?= $q['taller_id'] ? 'checked' : '' ?>></td>
        <?php if ($tipo === 'caja'): ?><td><input form="<?= e($fid) ?>" class="form-check-input" type="checkbox" name="en_usa" value="1" <?= $q['en_usa'] ? 'checked' : '' ?>></td><?php endif; ?>
        <td><form method="post" id="<?= e($fid) ?>"><?= csrf_campo() ?><input type="hidden" name="accion" value="equipo">
          <input type="hidden" name="tipo" value="<?= e($tipo) ?>"><input type="hidden" name="id" value="<?= e($q['id']) ?>">
          <button class="btn btn-sm btn-primary">Guardar</button></form></td>
        <?php endif; ?>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>

<?php else:
    $p = fn($k, $d = '') => (string)($_POST[$k] ?? $d);
    $err = fn($k) => isset($errores[$k]) ? '<div class="invalid-feedback d-block">' . e($errores[$k]) . '</div>' : '';
    $clientes = db()->query('SELECT id, nombre FROM clientes WHERE activo = 1 ORDER BY oculto DESC, nombre')->fetchAll(PDO::FETCH_KEY_PAIR);
    $tractos = equipo_disponible('tracto', null);
    $cajas = array_merge(equipo_disponible('caja', null), array_filter(equipo_disponible('caja', LUGAR_TIJUANA), fn($c) => !empty($c['en_usa'])));
?>
<div class="card mx-auto" style="max-width:900px">
  <div class="card-header">Capturar un viaje que ya va en camino <small class="text-muted fw-normal">— operador, tracto y caja escogidos a mano; sin fila y sin mensaje</small></div>
  <div class="card-body">
    <?php if ($errores): ?><div class="alert alert-danger">Revisa los campos marcados.</div><?php endif; ?>
    <form method="post" class="row g-3"><?= csrf_campo() ?><input type="hidden" name="accion" value="viaje">
      <div class="col-md-4"><label class="form-label">Salió de *</label><select class="form-select" name="lugar_salida_id" required><option value="">—</option>
        <?php foreach ($lugares as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= $p('lugar_salida_id') === (string)$lid ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?></select><?= $err('lugar_salida_id') ?></div>
      <div class="col-md-4"><label class="form-label">Va a (se reporta en) *</label><select class="form-select" name="lugar_reporte_id" required><option value="">—</option>
        <?php foreach ($lugares as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= $p('lugar_reporte_id') === (string)$lid ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?></select><?= $err('lugar_reporte_id') ?></div>
      <div class="col-md-4"><label class="form-label">Destino (opcional)</label><input class="form-control" name="destino" maxlength="150" value="<?= e($p('destino')) ?>" placeholder="Si no, el lugar de arriba"></div>
      <div class="col-md-4"><label class="form-label">Salió el *</label><input type="datetime-local" class="form-control" name="fecha_carga" value="<?= e($p('fecha_carga')) ?>" required><?= $err('fecha_carga') ?></div>
      <div class="col-md-4"><label class="form-label">Llega el (estimado)</label><input type="datetime-local" class="form-control" name="llegada_estimada" value="<?= e($p('llegada_estimada')) ?>"><?= $err('llegada_estimada') ?></div>
      <div class="col-md-4"><label class="form-label">Temperatura °F</label><input class="form-control" name="temperatura" value="<?= e($p('temperatura')) ?>" placeholder="Vacío = SECO"><?= $err('temperatura') ?></div>
      <div class="col-md-4"><label class="form-label">Operador *</label><select class="form-select" name="operador_id" required><option value="">—</option>
        <?php foreach (operadores_libres_todos() as $o): ?><option value="<?= e($o['id']) ?>" <?= $p('operador_id') === (string)$o['id'] ? 'selected' : '' ?>><?= e($o['nombre'] . ' — ' . $o['lugar'] . ($o['estado'] === 'no_disponible' ? ' (no disp.)' : '')) ?></option><?php endforeach; ?></select><?= $err('operador_id') ?></div>
      <div class="col-md-4"><label class="form-label">Tracto *</label><select class="form-select" name="tracto_id" required><option value="">—</option>
        <?php foreach ($tractos as $t): ?><option value="<?= e($t['id']) ?>" <?= $p('tracto_id') === (string)$t['id'] ? 'selected' : '' ?>><?= e($t['numero'] . ' — ' . $t['lugar'] . equipo_aviso_falla($t)) ?></option><?php endforeach; ?></select><?= $err('tracto_id') ?></div>
      <div class="col-md-4"><label class="form-label">Caja</label><select class="form-select" name="caja_id"><option value="">—</option>
        <?php foreach ($cajas as $c): ?><option value="<?= e($c['id']) ?>" <?= $p('caja_id') === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['numero'] . ' — ' . $c['lugar'] . (!empty($c['en_usa']) ? ' (en USA)' : '') . equipo_aviso_falla($c)) ?></option><?php endforeach; ?></select><?= $err('caja_id') ?></div>
      <div class="col-md-6"><label class="form-label">Cliente</label><select class="form-select" name="cliente_id">
        <?php foreach ($clientes as $cid => $cnom): ?><option value="<?= e($cid) ?>" <?= $p('cliente_id') === (string)$cid ? 'selected' : '' ?>><?= e($cnom) ?></option><?php endforeach; ?></select><?= $err('cliente_id') ?></div>
      <div class="col-md-6"><label class="form-label">Lugar de carga (opcional)</label><input class="form-control" name="lugar_carga" maxlength="150" value="<?= e($p('lugar_carga')) ?>"></div>
      <div class="col-12 d-flex gap-4">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="sigue_usa" value="1" id="sUsa" <?= $p('sigue_usa') ? 'checked' : '' ?>><label class="form-check-label" for="sUsa">La caja sigue a USA</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="vacio" value="1" id="sVac" <?= $p('vacio') ? 'checked' : '' ?>><label class="form-check-label" for="sVac">Va en vacío (sin cliente; caja opcional)</label></div>
      </div>
      <div class="col-12 text-end"><button class="btn btn-primary">Capturar viaje</button></div>
    </form>
  </div>
</div>
<?php endif; ?>
<?php pie();
