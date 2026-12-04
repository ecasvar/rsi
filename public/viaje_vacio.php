<?php
// Regreso en vacío (Tijuana → León/México), cuando sobran tractos y cajas en Tijuana.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/viajes.php';

$u = requerir_login();
$patioId = (int)$u['patio_id'];
if ($patioId !== PATIO_TIJUANA) {
    aviso('Los regresos en vacío los captura Tijuana.', 'warning');
    redirigir('/viajes.php');
}
$lugaresPatio = lugares_del_patio($patioId);
$destinos = lugares_del_patio(PATIO_LEON);
$salida = (int)($_POST['lugar_salida_id'] ?? $_GET['salida'] ?? array_key_first($lugaresPatio));
if (!isset($lugaresPatio[$salida])) {
    $salida = (int)array_key_first($lugaresPatio);
}

$errores = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    try {
        [$id, $errores] = viaje_crear_vacio($_POST, $u);
        if (!$errores) {
            aviso('Regreso en vacío ' . viaje_folio(['id' => $id]) . ' guardado.');
            redirigir('/viaje.php?id=' . $id);
        }
    } catch (RuntimeException $ex) {
        $errores['_'] = $ex->getMessage();
    }
}
$p = fn($k, $d = '') => e((string)($_POST[$k] ?? $d));
$err = fn($k) => isset($errores[$k]) ? '<div class="text-danger small">' . e($errores[$k]) . '</div>' : '';
$sig = siguiente_en_fila($patioId, $salida);

encabezado('Regreso en vacío', $u, 'viajes');
?>
<div class="card mx-auto" style="max-width:760px">
  <div class="card-header"><i class="bi bi-arrow-return-left"></i> Regreso en vacío</div>
  <div class="card-body">
    <p class="text-muted small">Sin cliente ni carga. El operador es el siguiente de la fila; el tracto es obligatorio y la caja opcional.</p>
    <?php foreach (['_', 'general'] as $k): ?><?php if (isset($errores[$k])): ?><div class="alert alert-danger"><?= e($errores[$k]) ?></div><?php endif; ?><?php endforeach; ?>
    <form method="get" class="mb-3">
      <label class="form-label">Sale de</label>
      <select class="form-select" name="salida" onchange="this.form.submit()">
        <?php foreach ($lugaresPatio as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= $lid === $salida ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?>
      </select>
    </form>
    <form method="post" class="row g-3"><?= csrf_campo() ?>
      <input type="hidden" name="lugar_salida_id" value="<?= e($salida) ?>">
      <div class="col-md-6"><label class="form-label">Sale el *</label>
        <input type="datetime-local" class="form-control" name="fecha_carga" value="<?= $p('fecha_carga', date('Y-m-d\TH:i')) ?>"><?= $err('fecha_carga') ?></div>
      <div class="col-md-6"><label class="form-label">Se reporta en *</label>
        <select class="form-select" name="lugar_reporte_id">
          <?php foreach ($destinos as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= (int)($_POST['lugar_reporte_id'] ?? 0) === $lid ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?>
        </select><?= $err('lugar_reporte_id') ?></div>
      <div class="col-md-6"><label class="form-label">Tracto *</label>
        <select class="form-select" name="tracto_id"><option value="">— Escoge —</option>
          <?php foreach (equipo_disponible('tracto', $salida) as $t): ?><option value="<?= e($t['id']) ?>" <?= (int)($_POST['tracto_id'] ?? 0) === (int)$t['id'] ? 'selected' : '' ?>><?= e($t['numero'] . equipo_aviso_falla($t)) ?></option><?php endforeach; ?>
        </select><?= $err('tracto_id') ?></div>
      <div class="col-md-6"><label class="form-label">Caja (opcional)</label>
        <select class="form-select" name="caja_id"><option value="">Sin caja (sólo tracto)</option>
          <?php foreach (equipo_disponible('caja', $salida) as $k): ?><option value="<?= e($k['id']) ?>" <?= (int)($_POST['caja_id'] ?? 0) === (int)$k['id'] ? 'selected' : '' ?>><?= e($k['numero']) ?><?= !empty($k['en_usa']) ? ' (en USA)' : '' ?><?= e(equipo_aviso_falla($k)) ?></option><?php endforeach; ?>
        </select><?= $err('caja_id') ?></div>
      <div class="col-md-6"><label class="form-label">Llegada estimada (opcional)</label>
        <input type="datetime-local" class="form-control" name="llegada_estimada" value="<?= $p('llegada_estimada') ?>"><?= $err('llegada_estimada') ?></div>
      <div class="col-md-6"><label class="form-label">Operador</label>
        <div class="form-control-plaintext"><?= $sig['operador'] ? '<span class="badge text-bg-primary">' . e($sig['operador']['nombre']) . '</span> <small class="text-muted">siguiente de la fila</small>' : '<span class="text-danger">No hay operador disponible en ' . e($lugaresPatio[$salida]) . '</span>' ?></div></div>
      <div class="col-12 d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="/viajes.php">Cancelar</a>
        <button class="btn btn-primary" <?= $sig['operador'] ? '' : 'disabled' ?>>Guardar regreso en vacío</button>
      </div>
    </form>
  </div>
</div>
<?php pie();
