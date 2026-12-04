<?php
// Detalle de un viaje: datos, mensaje para el operador, acciones y bitácora.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/ajustes.php';

$u = requerir_login();
$id = (int)($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    try {
        switch ((string)($_POST['accion'] ?? '')) {
            case 'asignar_operador':
                aviso('Operador asignado: ' . viaje_asignar_operador($id, $u) . '.');
                break;
            case 'asignar_tracto':
                viaje_asignar_tracto($id, (int)($_POST['tracto_id'] ?? 0), $u);
                aviso('Tracto asignado.');
                break;
            case 'reprogramar':
                viaje_reprogramar($id, (string)($_POST['fecha_carga'] ?? ''), (string)($_POST['llegada_estimada'] ?? ''), (string)($_POST['motivo'] ?? ''), $u);
                aviso('Viaje reprogramado. Operador, tracto y caja conservan el viaje.');
                break;
            case 'cancelar':
                viaje_cancelar($id, (string)($_POST['motivo'] ?? ''), $u);
                aviso('Viaje cancelado. El operador regresó a su lugar en la fila; tracto y caja quedaron libres.');
                break;
            case 'liberar':
                viaje_liberar($id, (string)($_POST['motivo_pidio'] ?? ''), (string)($_POST['regreso'] ?? ''), $u);
                aviso('Viaje liberado.');
                break;
            case 'falla':
                $vf = viaje_leer($id);
                $tipoF = (string)($_POST['tipo'] ?? '');
                $eqId = $vf && in_array($tipoF, ['tracto', 'caja'], true) ? (int)($vf[$tipoF . '_id'] ?? 0) : 0;
                if (!$eqId) {
                    throw new RuntimeException('Escoge si la falla es del tracto o de la caja.');
                }
                $nivelF = (string)($_POST['nivel'] ?? '');
                falla_reportar($tipoF, $eqId, $nivelF, (string)($_POST['descripcion'] ?? ''), $id, $u);
                $numF = falla_texto_corto($tipoF, (string)$vf[$tipoF]);
                if ($nivelF === 'alta') {
                    $termina = (int)$vf['lugar_reporte_id'] === LUGAR_TALLER && !($tipoF === 'caja' && $vf['sigue_usa'])
                        ? 'al liberarlo entra directo al taller de León'
                        : 'al liberarlo queda no apto en ' . $vf['lugar_reporte'] . ' para que lo revisen';
                    aviso("Falla ALTA reportada: $numF queda NO APTO. El viaje sigue igual; $termina.", 'warning');
                } else {
                    aviso("Falla " . NIVELES_FALLA[$nivelF][0] . " reportada en $numF: " . NIVELES_FALLA[$nivelF][1] . '. El viaje sigue igual.');
                }
                break;
            case 'ajuste_viaje':
                if (!es_sysadmin($u)) {
                    throw new RuntimeException('Acción no válida.');
                }
                ajuste_viaje_equipo($id, (string)($_POST['tipo'] ?? ''), (int)($_POST['nuevo_id'] ?? 0), $u);
                aviso('Viaje ajustado.');
                break;
            case 'llegada':
                viaje_llegada($id, (string)($_POST['llegada_estimada'] ?? ''), $u);
                aviso('Llegada estimada guardada.');
                break;
            default:
                throw new RuntimeException('Acción no válida.');
        }
    } catch (RuntimeException $ex) {
        aviso($ex->getMessage(), 'danger');
    }
    redirigir('/viaje.php?id=' . $id);
}

$v = viaje_leer($id);
if (!$v) {
    http_response_code(404);
    exit('Viaje no encontrado.');
}
$esMio = (int)$v['patio_id'] === (int)$u['patio_id'];
$loRecibo = (int)$v['patio_reporte_id'] === (int)$u['patio_id'];
if (!$esMio && !$loRecibo && es_sysadmin($u)) {
    // El sysadmin pasa solo al patio del viaje.
    $_SESSION['patio_trabajo'] = (int)$v['patio_id'];
    redirigir('/viaje.php?id=' . $id);
}
if (!$esMio && !$loRecibo) {
    http_response_code(404);
    exit('Viaje no encontrado.');
}
$estado = viaje_estado($v);
[$estadoTxt, $estadoCls] = ESTADOS_VIAJE[$estado];
$activo = $v['estado'] === 'activo';
$porCargar = $estado === 'por_cargar';
$wa = enlace_whatsapp($v);
$mensaje = mensaje_operador($v);
$tractosLibres = ($esMio && $activo && !$v['tracto_id']) ? equipo_disponible('tracto', (int)$v['lugar_salida_id']) : [];

$st = db()->prepare('SELECT b.fecha, b.evento, b.detalle, us.nombre AS usuario FROM bitacora_viajes b LEFT JOIN usuarios us ON us.id = b.usuario_id WHERE b.viaje_id = ? ORDER BY b.fecha, b.id');
$st->execute([$id]);
$bitacora = $st->fetchAll();
$st = db()->prepare('SELECT a.*, t.nombre AS le_tocaba, s.nombre AS asignado FROM bitacora_asignaciones a LEFT JOIN operadores t ON t.id = a.le_tocaba_id JOIN operadores s ON s.id = a.asignado_id WHERE a.viaje_id = ? ORDER BY a.fecha');
$st->execute([$id]);
$asignaciones = $st->fetchAll();

$fallasViaje = [];
foreach (['tracto', 'caja'] as $tf) {
    foreach (fallas_de_equipo($tf, $v[$tf . '_id'] ? (int)$v[$tf . '_id'] : null) as $f) {
        $f['equipo'] = falla_texto_corto($tf, (string)$v[$tf]);
        $fallasViaje[] = $f;
    }
}
$noApto = [];
foreach ($fallasViaje as $f) {
    if ($f['estado'] === 'no_apta') {
        $noApto[$f['tipo']] = true;
    }
}
$puedeFalla = $activo && ($v['tracto_id'] || $v['caja_id']);

$dt = fn($x) => $x ? date('Y-m-d\TH:i', strtotime((string)$x)) : '';
$fh = fn($x) => $x ? date('d/m/Y H:i', strtotime((string)$x)) : '—';

encabezado('Viaje ' . viaje_folio($v), $u, 'viajes');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h1 class="h4 mb-0">Viaje <?= e(viaje_folio($v)) ?> <span class="badge <?= e($estadoCls) ?>"><?= e($estadoTxt) ?></span>
    <?php if (viaje_atrasado($v)): ?><span class="badge e-atrasado"><i class="bi bi-exclamation-triangle"></i> Pasó su llegada estimada — revisar GPS</span><?php endif; ?>
  </h1>
  <a href="/viajes.php" class="btn btn-sm btn-outline-secondary">Regresar a viajes</a>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card mb-3">
      <div class="card-header">Datos del viaje <small class="text-muted fw-normal">— patio <?= e($v['patio']) ?>, capturó <?= e($v['capturo']) ?></small></div>
      <table class="table mb-0">
        <tr><th style="width:190px">Carga</th><td><?= e($fh($v['fecha_carga'])) ?> · sale de <b><?= e($v['lugar_salida']) ?></b></td></tr>
        <?php if ($v['vacio']): ?>
        <tr><th>Tipo</th><td><span class="badge text-bg-secondary">REGRESO EN VACÍO</span> sin cliente ni carga</td></tr>
        <?php else: ?>
        <tr><th>Cliente</th><td><?= e($v['cliente']) ?></td></tr>
        <tr><th>Lugar de carga</th><td><?= e($v['lugar_carga']) ?></td></tr>
        <?php endif; ?>
        <tr><th>Destino</th><td><?= e($v['destino']) ?><?= $v['sigue_usa'] ? ' <span class="badge text-bg-info">caja sigue a USA</span>' : '' ?></td></tr>
        <tr><th>Se reporta en</th><td><?= e($v['lugar_reporte']) ?></td></tr>
        <tr><th>Orden</th><td><?= e($v['orden'] ?? '—') ?></td></tr>
        <tr><th>Temperatura</th><td><b><?= e(viaje_temp_texto($v)) ?></b></td></tr>
        <tr><th>Llegada estimada</th><td><?= e($fh($v['llegada_estimada'])) ?></td></tr>
        <tr><th>Maniobras</th><td><?= e($v['maniobras'] ?? '—') ?></td></tr>
        <tr><th>Operador</th><td><?= $v['operador'] ? e($v['operador']) : '<span class="badge text-bg-warning">Sin operador</span>' ?></td></tr>
        <tr><th>Tracto</th><td><?= $v['tracto'] ? e($v['tracto']) : '<span class="badge text-bg-warning">Pendiente</span>' ?></td></tr>
        <tr><th>Caja</th><td><?= $v['caja'] ? e($v['caja']) . ($v['caja_tamano'] === '48' ? ' (48 pies)' : '') : 'Sin caja (sólo tracto)' ?></td></tr>
      </table>
    </div>

    <div class="card mb-3">
      <div class="card-header">Bitácora del viaje</div>
      <table class="table table-sm mb-0">
        <?php foreach ($bitacora as $b): ?>
        <tr><td class="num small text-nowrap"><?= e($fh($b['fecha'])) ?></td><td class="small"><?= e($b['detalle']) ?></td><td class="small text-muted"><?= e($b['usuario'] ?? 'Sistema') ?></td></tr>
        <?php endforeach; ?>
      </table>
      <?php foreach ($asignaciones as $a): ?>
      <div class="card-footer small">
        <b>Asignación:</b> le tocaba (primero de toda la fila) a <?= e($a['le_tocaba'] ?? '—') ?>; se le dio a <b><?= e($a['asignado']) ?></b> (primero en el lugar de salida).
        <?= $a['saltados'] ? 'Se saltó a: ' . e($a['saltados']) . '.' : 'No se saltó a nadie.' ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="col-lg-5">
    <?php if ($v['operador_id'] && $activo): ?>
    <?php if (!$porCargar): $seg = mensaje_seguimiento($v); $waSeg = enlace_whatsapp($v, $seg); ?>
    <div class="card mb-3">
      <div class="card-header">Seguimiento <small class="text-muted fw-normal">— ya va en camino con sus datos y papeles</small></div>
      <div class="card-body">
        <div class="mensaje-op border rounded p-2 bg-light mb-2"><?= e($seg) ?></div>
        <?php if ($waSeg): ?>
          <a class="btn btn-wa" target="_blank" rel="noopener" href="<?= e($waSeg) ?>"><i class="bi bi-whatsapp"></i> Preguntar cómo va</a>
        <?php else: ?>
          <div class="small text-danger mb-2">El operador no tiene celular registrado; usa "Copiar".</div>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary" data-copiar="<?= e($seg) ?>"><i class="bi bi-clipboard"></i> Copiar</button>
        <div class="form-text">En WhatsApp puedes cambiar el texto antes de enviarlo.</div>
      </div>
    </div>
    <?php endif; ?>
    <div class="card mb-3 <?= isset($_GET['wa']) ? 'border-success border-2' : '' ?>">
      <div class="card-header"><?= $porCargar ? 'Mensaje para el operador' : 'Datos del viaje <small class="text-muted fw-normal">— por si hay que reenviarlos</small>' ?></div>
      <div class="card-body">
        <div class="mensaje-op border rounded p-2 bg-light mb-2"><?= e($mensaje) ?></div>
        <?php if ($wa && $porCargar): ?>
          <a class="btn btn-wa" target="_blank" rel="noopener" href="<?= e($wa) ?>"><i class="bi bi-whatsapp"></i> Enviar por WhatsApp</a>
        <?php elseif (!$wa && $porCargar): ?>
          <div class="small text-danger mb-2">El operador no tiene celular registrado; usa "Copiar mensaje".</div>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary" data-copiar="<?= e($mensaje) ?>"><i class="bi bi-clipboard"></i> Copiar mensaje</button>
      </div>
    </div>
    <?php endif; ?>

    <?php if (!$esMio && $loRecibo && $activo && !$porCargar): ?>
    <div class="card mb-3"><div class="card-header">Acciones (patio que recibe)</div><div class="card-body d-grid">
      <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#mLiberar"><i class="bi bi-check2-circle"></i> Liberar viaje</button>
    </div></div>
    <?php endif; ?>
    <?php if ($esMio && $activo): ?>
    <div class="card mb-3">
      <div class="card-header">Acciones</div>
      <div class="card-body d-grid gap-2">
        <?php if (!$v['operador_id']): ?>
        <form method="post"><?= csrf_campo() ?><input type="hidden" name="accion" value="asignar_operador">
          <button class="btn btn-primary w-100"><i class="bi bi-person-plus"></i> Asignar operador (siguiente de la fila en <?= e($v['lugar_salida']) ?>)</button></form>
        <?php endif; ?>
        <?php if (!$v['tracto_id']): ?>
        <form method="post" class="input-group"><?= csrf_campo() ?><input type="hidden" name="accion" value="asignar_tracto">
          <select class="form-select" name="tracto_id" required><option value="">Tracto…</option>
            <?php foreach ($tractosLibres as $t): ?><option value="<?= e($t['id']) ?>"><?= e($t['numero'] . equipo_aviso_falla($t)) ?></option><?php endforeach; ?></select>
          <button class="btn btn-primary">Asignar tracto</button></form>
        <?php endif; ?>
        <?php if ($porCargar): ?>
          <?php if (!$v['vacio']): ?><a class="btn btn-outline-secondary" href="/viaje_form.php?id=<?= e($v['id']) ?>"><i class="bi bi-pencil"></i> Corregir datos</a><?php endif; ?>
          <button class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#mReprogramar"><i class="bi bi-calendar-event"></i> Reprogramar</button>
          <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#mCancelar"><i class="bi bi-x-circle"></i> Cancelar viaje</button>
        <?php else: ?>
          <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#mLiberar"><i class="bi bi-check2-circle"></i> Liberar viaje</button>
          <div class="small text-muted mt-1">Cambio a medio viaje:</div>
          <div class="btn-group">
            <a class="btn btn-outline-secondary" href="/viaje_cambio.php?id=<?= e($v['id']) ?>&tipo=operador">Operador</a>
            <a class="btn btn-outline-secondary" href="/viaje_cambio.php?id=<?= e($v['id']) ?>&tipo=tracto">Tracto</a>
            <?php if ($v['caja_id']): ?><a class="btn btn-outline-secondary" href="/viaje_cambio.php?id=<?= e($v['id']) ?>&tipo=caja">Caja</a><?php endif; ?>
          </div>
        <?php endif; ?>
        <form method="post" class="input-group mt-2"><?= csrf_campo() ?><input type="hidden" name="accion" value="llegada">
          <span class="input-group-text">Llegada est.</span>
          <input type="datetime-local" class="form-control" name="llegada_estimada" value="<?= e($dt($v['llegada_estimada'])) ?>">
          <button class="btn btn-outline-primary">Guardar</button></form>
      </div>
    </div>
    <?php endif; ?>

    <?php if (es_sysadmin($u) && $activo): ?>
    <div class="card mb-3 border-dark">
      <div class="card-header"><i class="bi bi-shield-lock"></i> Ajuste sysadmin <small class="text-muted fw-normal">— cambia sin trámites; el operador que sale regresa a su lugar en la fila</small></div>
      <div class="card-body d-grid gap-2">
        <?php
        $opcionesAjuste = [
            'operador' => array_map(fn($o) => [$o['id'], $o['nombre'] . ' — ' . $o['lugar']], operadores_libres_todos()),
            'tracto'   => array_map(fn($t) => [$t['id'], $t['numero'] . ' — ' . $t['lugar']], equipo_disponible('tracto', null)),
            'caja'     => array_map(fn($c) => [$c['id'], $c['numero'] . ' — ' . $c['lugar'] . (!empty($c['en_usa']) ? ' (en USA)' : '')],
                              array_merge(equipo_disponible('caja', null), array_filter(equipo_disponible('caja', LUGAR_TIJUANA), fn($c) => !empty($c['en_usa'])))),
        ];
        foreach ($opcionesAjuste as $tipoA => $ops): ?>
        <form method="post" class="input-group input-group-sm"><?= csrf_campo() ?><input type="hidden" name="accion" value="ajuste_viaje"><input type="hidden" name="tipo" value="<?= e($tipoA) ?>">
          <span class="input-group-text text-wrap text-start" style="max-width:55%"><?= e(ucfirst($tipoA)) ?>: <?= e($v[$tipoA] ?? "—") ?></span>
          <select class="form-select" name="nuevo_id" required><option value="">Cambiar por…</option>
            <?php foreach ($ops as [$oid, $otxt]): ?><option value="<?= e($oid) ?>"><?= e($otxt) ?></option><?php endforeach; ?></select>
          <button class="btn btn-dark">Cambiar</button></form>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($fallasViaje || $puedeFalla): ?>
    <div class="card mb-3 <?= $fallasViaje ? 'border-warning' : '' ?>">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-wrench-adjustable"></i> Fallas del tracto y la caja</span>
        <?php if ($puedeFalla): ?><button class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#mFalla"><i class="bi bi-exclamation-octagon"></i> Reportar falla</button><?php endif; ?>
      </div>
      <?php if (!$fallasViaje): ?>
        <div class="card-body small text-muted">Sin fallas reportadas. Reportar una falla sólo avisa: el viaje sigue igual.</div>
      <?php else: ?>
      <ul class="list-group list-group-flush small">
        <?php foreach ($fallasViaje as $f): ?>
        <li class="list-group-item">
          <span class="badge <?= e(NIVELES_FALLA[$f['nivel']][2]) ?>"><?= e(NIVELES_FALLA[$f['nivel']][0]) ?></span>
          <b><?= e($f['equipo']) ?></b>: <?= e($f['descripcion']) ?>
          <?php if ($f['estado'] === 'no_apta'): ?><span class="badge text-bg-danger">NO APTO</span><?php endif; ?>
          <div class="text-muted"><?= e(NIVELES_FALLA[$f['nivel']][1]) ?> · reportada <?= e($fh($f['reportada_en'])) ?></div>
        </li>
        <?php endforeach; ?>
      </ul>
      <div class="card-footer small"><a href="/taller.php#fallas">Ver y resolver en Taller / USA</a></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($puedeFalla): ?>
<div class="modal fade" id="mFalla" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="falla">
  <div class="modal-header"><h5 class="modal-title">Reportar falla — <?= e(viaje_folio($v)) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="alert alert-info small py-2">Sólo es un aviso: el viaje <b>sigue igual</b> con el mismo tracto y caja. Si hay que cambiar la unidad en el camino, usa <b>Cambio a medio viaje</b>.</div>
    <label class="form-label">¿De qué es la falla? *</label>
    <div class="mb-2">
      <?php if ($v['tracto_id']): ?><div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="tipo" value="tracto" id="fTr" required><label class="form-check-label" for="fTr">Tracto <?= e($v['tracto']) ?></label></div><?php endif; ?>
      <?php if ($v['caja_id']): ?><div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="tipo" value="caja" id="fCj" required><label class="form-check-label" for="fCj">Caja <?= e($v['caja']) ?></label></div><?php endif; ?>
    </div>
    <label class="form-label">¿Qué tiene? *</label>
    <input class="form-control mb-2" name="descripcion" maxlength="300" required placeholder="Ej. no trae luz trasera">
    <label class="form-label">Nivel *</label>
    <?php foreach (NIVELES_FALLA as $k => [$nom, $que, $cls]): ?>
    <div class="form-check mb-1"><input class="form-check-input" type="radio" name="nivel" value="<?= e($k) ?>" id="n_<?= e($k) ?>" required>
      <label class="form-check-label" for="n_<?= e($k) ?>"><span class="badge <?= e($cls) ?>"><?= e($nom) ?></span> <?= e($que) ?><div class="small text-muted"><?= e(EJEMPLOS_FALLA[$k]) ?></div></label></div>
    <?php endforeach; ?>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button class="btn btn-danger">Reportar falla</button></div>
</form></div></div>
<?php endif; ?>

<?php if (($esMio || $loRecibo) && $activo && !$porCargar): ?>
<div class="modal fade" id="mLiberar" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="liberar">
  <div class="modal-header"><h5 class="modal-title">Liberar <?= e(viaje_folio($v)) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <?php if (!$v['operador_id'] || !$v['tracto_id']): ?>
      <div class="alert alert-danger">Para liberar, el viaje debe tener operador y tracto.</div>
    <?php endif; ?>
    <ul class="small">
      <li><b><?= e($v['operador'] ?? '—') ?></b> se forma <b>al final de la fila</b> en <?= e($v['lugar_reporte']) ?>.</li>
      <li>Tracto <?= e($v['tracto'] ?? '—') ?> <?= isset($noApto['tracto']) ? 'queda en ' . e($v['lugar_reporte']) . ' <b>NO APTO</b> (ver abajo)' : 'queda disponible en ' . e($v['lugar_reporte']) ?>.</li>
      <li><?= !$v['caja_id'] ? 'Va sin caja.' : ($v['sigue_usa'] ? 'Caja ' . e($v['caja']) . ' <b>sigue a USA</b>: queda en Tijuana marcada "En USA".' : 'Caja ' . e($v['caja']) . (isset($noApto['caja']) ? ' queda en ' . e($v['lugar_reporte']) . ' <b>NO APTA</b> (ver abajo)' : ' queda disponible en ' . e($v['lugar_reporte'])) . '.') ?></li>
    </ul>
    <?php foreach ($fallasViaje as $f): $irTaller = (int)$v['lugar_reporte_id'] === LUGAR_TALLER && !($f['tipo'] === 'caja' && $v['sigue_usa']); ?>
      <div class="alert <?= $f['estado'] === 'no_apta' ? 'alert-danger' : 'alert-warning' ?> small py-2 mb-2">
        <b><?= e($f['equipo']) ?></b> trae falla <b><?= e(mb_strtolower(NIVELES_FALLA[$f['nivel']][0])) ?></b>: <?= e($f['descripcion']) ?>.
        <?php if ($f['estado'] === 'no_apta'): ?>
          <?= $irTaller ? 'Está <b>NO APTO</b>: al liberar <b>entra directo al taller</b>.' : 'Está <b>NO APTO</b>: queda en ' . e($v['lugar_reporte']) . ' sin poder usarse hasta que lo revisen.' ?>
        <?php else: ?>
          Queda disponible, marcado con su falla para que la revisen.
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <label class="form-label">¿El operador pidió algo?</label>
    <select class="form-select mb-2" name="motivo_pidio">
      <option value="">No, se forma normal</option>
      <?php foreach (MOTIVOS_NO_DISP as $k => $t): ?><option value="<?= e($k) ?>"><?= e($t) ?></option><?php endforeach; ?>
    </select>
    <label class="form-label small">Regresa el (si pidió algo; vacío = sin fecha)</label>
    <input type="date" class="form-control" name="regreso" min="<?= e(date('Y-m-d')) ?>">
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">No</button><button class="btn btn-success">Sí, liberar</button></div>
</form></div></div>
<?php endif; ?>

<?php if ($esMio && $porCargar && $activo): ?>
<div class="modal fade" id="mReprogramar" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="reprogramar">
  <div class="modal-header"><h5 class="modal-title">Reprogramar <?= e(viaje_folio($v)) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <div class="mb-2"><label class="form-label">Nueva fecha y hora de carga</label><input type="datetime-local" class="form-control" name="fecha_carga" value="<?= e($dt($v['fecha_carga'])) ?>" required></div>
    <div class="mb-2"><label class="form-label">Llegada estimada (opcional)</label><input type="datetime-local" class="form-control" name="llegada_estimada" value="<?= e($dt($v['llegada_estimada'])) ?>"></div>
    <label class="form-label">Motivo *</label><input class="form-control" name="motivo" maxlength="300" required placeholder="Ej. el cliente cambió al día 3">
    <div class="form-text">Operador, tracto y caja conservan el viaje.</div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">No</button><button class="btn btn-primary">Guardar</button></div>
</form></div></div>

<div class="modal fade" id="mCancelar" tabindex="-1"><div class="modal-dialog"><form method="post" class="modal-content">
  <?= csrf_campo() ?><input type="hidden" name="accion" value="cancelar">
  <div class="modal-header"><h5 class="modal-title text-danger">Cancelar <?= e(viaje_folio($v)) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
  <div class="modal-body">
    <p><?= $v['operador'] ? e($v['operador']) . ' <b>regresa a su lugar</b> en la fila. ' : '' ?>Tracto y caja quedan disponibles. No se puede deshacer.</p>
    <label class="form-label">Motivo *</label><textarea class="form-control" name="motivo" rows="2" maxlength="300" required></textarea>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">No</button><button class="btn btn-danger">Sí, cancelar</button></div>
</form></div></div>
<?php endif; ?>

<script>
document.querySelectorAll('[data-copiar]').forEach(function (b) {
  b.addEventListener('click', function () {
    var t = b.innerHTML;
    navigator.clipboard.writeText(b.dataset.copiar).then(function () {
      b.innerHTML = '<i class="bi bi-check2"></i> Copiado';
      setTimeout(function () { b.innerHTML = t; }, 1500);
    });
  });
});
</script>
<?php pie();
