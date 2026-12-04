<?php
// Nuevo viaje (?salida=lugar_id) o corrección de uno por cargar (?id=...).
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/viajes.php';

$u = requerir_login();
$patioId = (int)$u['patio_id'];
$lugaresPatio = lugares_del_patio($patioId);

$viaje = null;
if (isset($_GET['id'])) {
    $viaje = viaje_leer((int)$_GET['id']);
    if (!$viaje || (int)$viaje['patio_id'] !== $patioId) {
        http_response_code(404);
        exit('Viaje no encontrado.');
    }
    if (!empty($viaje['vacio'])) {
        aviso('Un regreso en vacío no se corrige: reprográmalo o cancélalo.', 'warning');
        redirigir('/viaje.php?id=' . $viaje['id']);
    }
    if (viaje_estado($viaje) !== 'por_cargar') {
        aviso('Sólo se corrige un viaje mientras está por cargar.', 'warning');
        redirigir('/viaje.php?id=' . $viaje['id']);
    }
}

$salida = $viaje ? (int)$viaje['lugar_salida_id'] : (int)($_POST['lugar_salida_id'] ?? $_GET['salida'] ?? array_key_first($lugaresPatio));
if (!isset($lugaresPatio[$salida])) {
    $salida = (int)array_key_first($lugaresPatio);
}

$valores = $viaje ?? [
    'fecha_carga' => '', 'cliente_id' => 0, 'lugar_carga' => '', 'destino' => '', 'sigue_usa' => 0,
    'lugar_reporte_id' => 0, 'orden' => '', 'seco' => 0, 'temperatura' => '', 'llegada_estimada' => '',
    'maniobras' => '', 'tracto_id' => null, 'caja_id' => 0,
];
$sinOperador = false;
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $sinOperador = !empty($_POST['sin_operador']);
    [$val, $errores] = viaje_validar($_POST, $u, $viaje);
    $valores = array_merge($valores, $_POST, $val);
    if (!$errores) {
        try {
            if ($viaje) {
                viaje_corregir((int)$viaje['id'], $val, $u);
                aviso('Viaje corregido.');
                redirigir('/viaje.php?id=' . $viaje['id']);
            }
            $id = viaje_crear($val, $sinOperador, $u);
            aviso('Viaje ' . viaje_folio(['id' => $id]) . ' guardado.');
            redirigir('/viaje.php?id=' . $id . (!empty($_POST['enviar_wa']) ? '&wa=1' : ''));
        } catch (RuntimeException $ex) {
            $errores['_'] = $ex->getMessage();
        }
    }
}

$clientes = db()->query('SELECT id, nombre FROM clientes WHERE activo = 1 AND oculto = 0 ORDER BY nombre')->fetchAll(PDO::FETCH_KEY_PAIR);
$todosLugares = db()->query('SELECT l.id, l.nombre, l.patio_id, p.nombre AS patio FROM lugares l JOIN patios p ON p.id = l.patio_id ORDER BY l.orden')->fetchAll();
$tractos = equipo_disponible('tracto', $salida, $viaje['id'] ?? null);
$cajas = equipo_disponible('caja', $salida, $viaje['id'] ?? null);
$sig = $viaje ? null : siguiente_en_fila($patioId, $salida);
$despues = [];
if ($sig && $sig['operador']) {
    foreach (proximos_en_fila($patioId, $salida, 4) as $p) {
        if ((int)$p['id'] !== (int)$sig['operador']['id']) {
            $despues[] = $p;
        }
    }
    $despues = array_slice($despues, 0, 3);
}

$dt = fn($x) => $x ? date('Y-m-d\TH:i', strtotime((string)$x)) : '';
$err = fn($k) => isset($errores[$k]) ? '<div class="invalid-feedback d-block">' . e($errores[$k]) . '</div>' : '';
$inv = fn($k) => isset($errores[$k]) ? ' is-invalid' : '';

encabezado($viaje ? 'Corregir ' . viaje_folio($viaje) : 'Nuevo viaje', $u, 'viajes');
?>
<div class="card mx-auto" style="max-width:900px">
  <div class="card-header"><i class="bi bi-<?= $viaje ? 'pencil' : 'plus-circle' ?>"></i>
    <?= $viaje ? 'Corregir viaje ' . e(viaje_folio($viaje)) : 'Nuevo viaje' ?></div>
  <div class="card-body">
    <?php if (isset($errores['_'])): ?><div class="alert alert-danger"><?= e($errores['_']) ?></div><?php endif; ?>
    <?php if ($errores && !isset($errores['_'])): ?><div class="alert alert-danger py-2">Revisa los datos marcados en rojo.</div><?php endif; ?>

    <?php if (!$viaje): ?>
    <div class="mb-3">
      <label class="form-label d-block">Sale de</label>
      <div class="btn-group">
        <?php foreach ($lugaresPatio as $lid => $lnom): ?>
        <a class="btn btn<?= $lid === $salida ? '' : '-outline' ?>-primary" href="/viaje_form.php?salida=<?= e($lid) ?>"><?= e($lnom) ?></a>
        <?php endforeach; ?>
      </div>
      <div class="form-text">Define de dónde salen operador, tracto y caja. Al cambiarlo se recarga la página (captura primero el lugar de salida).</div>
    </div>
    <?php else: ?>
    <p class="text-muted small">Sale de <b><?= e($viaje['lugar_salida']) ?></b> · Carga <?= e(date('d/m/Y H:i', strtotime($viaje['fecha_carga']))) ?>
      (para cambiar la fecha usa <b>Reprogramar</b>) · Operador: <?= e($viaje['operador'] ?? 'sin operador') ?></p>
    <?php endif; ?>

    <form method="post" class="row g-3" novalidate>
      <?= csrf_campo() ?>
      <input type="hidden" name="lugar_salida_id" value="<?= e($salida) ?>">

      <?php if (!$viaje): ?>
      <div class="col-md-4"><label class="form-label">Fecha y hora de carga *</label>
        <input type="datetime-local" class="form-control<?= $inv('fecha_carga') ?>" name="fecha_carga" value="<?= e($dt($valores['fecha_carga'])) ?>"><?= $err('fecha_carga') ?></div>
      <?php endif; ?>
      <div class="col-md-4"><label class="form-label">Cliente *</label>
        <select class="form-select<?= $inv('cliente_id') ?>" name="cliente_id">
          <option value="">— Escoge —</option>
          <?php foreach ($clientes as $cid => $cnom): ?><option value="<?= e($cid) ?>" <?= (int)$valores['cliente_id'] === (int)$cid ? 'selected' : '' ?>><?= e($cnom) ?></option><?php endforeach; ?>
        </select><?= $err('cliente_id') ?></div>
      <div class="col-md-4"><label class="form-label">Lugar de carga *</label>
        <input class="form-control<?= $inv('lugar_carga') ?>" name="lugar_carga" value="<?= e($valores['lugar_carga']) ?>" maxlength="150" placeholder="Escríbelo a mano"><?= $err('lugar_carga') ?></div>

      <div class="col-md-6"><label class="form-label">Destino (dónde se entrega) *</label>
        <input class="form-control<?= $inv('destino') ?>" name="destino" value="<?= e($valores['destino']) ?>" maxlength="150" placeholder="Ej. WALMART CULIACAN">
        <?php if ($patioId !== PATIO_TIJUANA): ?>
        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="sigue_usa" value="1" id="usa" <?= !empty($valores['sigue_usa']) ? 'checked' : '' ?>>
          <label class="form-check-label small" for="usa">La caja sigue a USA (se deja en Tijuana)</label></div><?php endif; ?><?= $err('destino') ?><?= $err('sigue_usa') ?></div>
      <div class="col-md-6"><label class="form-label">Se reporta en *</label>
        <select class="form-select<?= $inv('lugar_reporte_id') ?>" name="lugar_reporte_id">
          <option value="">— Escoge —</option>
          <?php foreach ($todosLugares as $l): if ($patioId === PATIO_TIJUANA && (int)$l['patio_id'] !== PATIO_LEON) continue; ?><option value="<?= e($l['id']) ?>" <?= (int)$valores['lugar_reporte_id'] === (int)$l['id'] ? 'selected' : '' ?>><?= e($l['nombre']) ?> (fila de <?= e($l['patio']) ?>)</option><?php endforeach; ?>
        </select>
        <div class="form-text">Ahí quedan tracto y caja al liberar, y el operador se forma en esa fila.</div><?= $err('lugar_reporte_id') ?></div>

      <div class="col-md-3"><label class="form-label">Orden</label>
        <input class="form-control<?= $inv('orden') ?>" name="orden" value="<?= e($valores['orden']) ?>" maxlength="80"><?= $err('orden') ?></div>
      <div class="col-md-3"><label class="form-label">Temperatura *</label>
        <div class="input-group"><input type="number" class="form-control<?= $inv('temperatura') ?>" name="temperatura" value="<?= e($valores['temperatura']) ?>" step="1"><span class="input-group-text">°F</span></div>
        <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="seco" value="1" id="seco" <?= !empty($valores['seco']) ? 'checked' : '' ?>>
          <label class="form-check-label small" for="seco">SECO (sin thermo)</label></div><?= $err('temperatura') ?></div>
      <div class="col-md-3"><label class="form-label">Llegada estimada <small class="text-muted">(opcional, ya con 2 h)</small></label>
        <input type="datetime-local" class="form-control<?= $inv('llegada_estimada') ?>" name="llegada_estimada" value="<?= e($dt($valores['llegada_estimada'])) ?>"><?= $err('llegada_estimada') ?></div>
      <div class="col-md-3"><label class="form-label">Maniobras <small class="text-muted">(opcional)</small></label>
        <input class="form-control<?= $inv('maniobras') ?>" name="maniobras" value="<?= e($valores['maniobras']) ?>" maxlength="100"><?= $err('maniobras') ?></div>

      <div class="col-12"><hr class="my-1"><h6 class="mb-0">Asignación — sale de <?= e($lugaresPatio[$salida]) ?></h6></div>

      <div class="col-md-4">
        <?php if ($viaje): ?>
          <div class="form-label">Operador</div>
          <div class="fs-6 fw-bold"><?= e($viaje['operador'] ?? 'Sin operador') ?></div>
        <?php else: ?>
          <div class="form-label">Operador <span class="badge text-bg-light border"><i class="bi bi-lock"></i> por turno</span></div>
          <?php if ($sig['operador']): ?>
            <div class="fs-5 fw-bold"><i class="bi bi-person-fill"></i> <?= e($sig['operador']['nombre']) ?></div>
          <?php else: ?>
            <div class="text-danger fw-semibold">No hay operador disponible en <?= e($lugaresPatio[$salida]) ?></div>
          <?php endif; ?>
          <?php foreach ($sig['saltados'] as $s): ?><div class="form-text">Se salta: <?= e($s['nombre']) ?> — <?= e($s['motivo']) ?></div><?php endforeach; ?>
          <?php if ($despues): ?>
          <div class="small mt-2 border rounded p-2 bg-light"><b>Después siguen:</b>
            <ol class="mb-0 ps-3"><?php foreach ($despues as $d): ?><li><?= e($d['nombre']) ?></li><?php endforeach; ?></ol></div>
          <?php endif; ?>
          <div class="form-check mt-2"><input class="form-check-input" type="checkbox" name="sin_operador" value="1" id="sinop" <?= ($sinOperador || !$sig['operador']) ? 'checked' : '' ?> <?= !$sig['operador'] ? 'onclick="return false"' : '' ?>>
            <label class="form-check-label small" for="sinop">Guardar sin operador (se asigna después)</label></div>
        <?php endif; ?>
      </div>
      <div class="col-md-4"><label class="form-label">Tracto <small class="text-muted">(puede quedar pendiente)</small></label>
        <select class="form-select<?= $inv('tracto_id') ?>" name="tracto_id">
          <option value="">— Pendiente —</option>
          <?php foreach ($tractos as $t): ?><option value="<?= e($t['id']) ?>" <?= (int)($valores['tracto_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['numero'] . equipo_aviso_falla($t)) ?></option><?php endforeach; ?>
        </select>
        <div class="form-text">Sólo disponibles en <?= e($lugaresPatio[$salida]) ?> y no comprometidos.</div><?= $err('tracto_id') ?></div>
      <div class="col-md-4"><label class="form-label">Caja *</label>
        <select class="form-select<?= $inv('caja_id') ?>" name="caja_id">
          <option value="">— Escoge —</option>
          <?php foreach ($cajas as $k): ?><option value="<?= e($k['id']) ?>" <?= (int)$valores['caja_id'] === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['numero']) ?><?= $k['tamano'] === '48' ? ' (48 pies)' : '' ?><?= !empty($k['en_usa']) ? ' (regresa de USA)' : '' ?><?= e(equipo_aviso_falla($k)) ?></option><?php endforeach; ?>
        </select><?= $err('caja_id') ?></div>

      <div class="col-12 d-flex gap-2 justify-content-end">
        <a class="btn btn-outline-secondary" href="<?= $viaje ? '/viaje.php?id=' . e($viaje['id']) : '/viajes.php' ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar<?= $viaje ? ' corrección' : ' viaje' ?></button>
        <?php if (!$viaje): ?><button class="btn btn-wa" name="enviar_wa" value="1"><i class="bi bi-whatsapp"></i> Guardar y enviar por WhatsApp</button><?php endif; ?>
      </div>
    </form>
  </div>
</div>
<?php pie();
