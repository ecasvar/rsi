<?php
// Cambio a medio viaje: ?id=viaje&tipo=operador|tracto|caja
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/fallas.php';

$u = requerir_login();
$id = (int)($_GET['id'] ?? 0);
$tipo = (string)($_GET['tipo'] ?? '');
if (!in_array($tipo, ['operador', 'tracto', 'caja'], true)) {
    http_response_code(404);
    exit('Tipo de cambio no válido.');
}
$v = viaje_leer($id);
if (!$v || (int)$v['patio_id'] !== (int)$u['patio_id'] || $v['estado'] !== 'activo' || viaje_estado($v) !== 'en_viaje') {
    aviso('Ese viaje no admite cambios a medio viaje (debe estar cargando / en viaje y ser de tu patio).', 'warning');
    redirigir('/viaje.php?id=' . $id);
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    try {
        if ($tipo === 'operador') {
            viaje_cambiar_operador($id, $_POST, $u);
        } else {
            viaje_cambiar_equipo($id, $tipo, $_POST, $u);
        }
        aviso('Cambio guardado en la bitácora del viaje.');
        redirigir('/viaje.php?id=' . $id);
    } catch (RuntimeException $ex) {
        $error = $ex->getMessage();
    }
}

$p = fn($k, $d = '') => e((string)($_POST[$k] ?? $d));
$lugares = db()->query('SELECT id, nombre FROM lugares ORDER BY orden')->fetchAll(PDO::FETCH_KEY_PAIR);
$titulos = ['operador' => 'operador', 'tracto' => 'tracto', 'caja' => 'caja'];

encabezado('Cambio a medio viaje', $u, 'viajes');
?>
<div class="card mx-auto" style="max-width:760px">
  <div class="card-header"><i class="bi bi-arrow-left-right"></i> Cambio de <?= e($titulos[$tipo]) ?> — <?= e(viaje_folio($v)) ?></div>
  <div class="card-body">
    <p class="text-muted small">Actual: <?= e($v['operador'] ?? 'sin operador') ?> · Tracto <?= e($v['tracto'] ?? 'pendiente') ?> · Caja <?= e($v['caja']) ?> · <?= e($v['destino']) ?></p>
    <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="row g-3">
      <?= csrf_campo() ?>

      <?php if ($tipo === 'operador'): ?>
        <div class="col-md-6"><label class="form-label">Nuevo operador (lo escoge logística) *</label>
          <select class="form-select" name="nuevo_operador_id" required>
            <option value="">— Escoge —</option>
            <?php foreach (operadores_para_reemplazo() as $o): ?>
            <option value="<?= e($o['id']) ?>" <?= (int)($_POST['nuevo_operador_id'] ?? 0) === (int)$o['id'] ? 'selected' : '' ?>><?= e($o['nombre']) ?> — <?= e($o['lugar']) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Disponibles de cualquier lugar. El reemplazo sale de la fila.</div></div>
        <div class="col-md-6"><label class="form-label">Qué pasa con <?= e($v['operador']) ?> *</label>
          <select class="form-select" name="motivo_sale" required>
            <option value="">— Escoge —</option>
            <?php foreach (MOTIVOS_NO_DISP as $k => $t): ?><option value="<?= e($k) ?>" <?= ($_POST['motivo_sale'] ?? '') === $k ? 'selected' : '' ?>><?= e($t) ?></option><?php endforeach; ?>
          </select></div>
        <div class="col-md-6"><label class="form-label">En qué lugar queda (su fila) *</label>
          <select class="form-select" name="lugar_sale_id">
            <?php foreach ($lugares as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= (int)($_POST['lugar_sale_id'] ?? $v['lugar_salida_id']) === (int)$lid ? 'selected' : '' ?>><?= e($lnom) ?></option><?php endforeach; ?>
          </select>
          <div class="form-text">Queda formado al final y no disponible hasta "Ya se reportó".</div></div>
        <div class="col-md-6"><label class="form-label">Regresa el (opcional)</label>
          <input type="date" class="form-control" name="regreso_sale" value="<?= $p('regreso_sale') ?>" min="<?= e(date('Y-m-d')) ?>"></div>
      <?php else: ?>
        <?php if ($tipo === 'caja'): ?>
        <div class="col-12"><div class="alert alert-warning mb-0">
          <b>¿Cómo va la caja <?= e($v['caja']) ?>?</b> *
          <?php foreach (['vacia' => 'Va <b>vacía</b>: sólo se cambia la caja.', 'trasbordo' => 'Va <b>cargada</b>: se hace <b>trasbordo</b> (la carga pasa a la nueva caja).'] as $k => $t): ?>
          <div class="form-check mt-1"><input class="form-check-input" type="radio" name="caja_como" value="<?= e($k) ?>" id="como_<?= e($k) ?>" required <?= ($_POST['caja_como'] ?? '') === $k ? 'checked' : '' ?>>
            <label class="form-check-label" for="como_<?= e($k) ?>"><?= $t ?></label></div>
          <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <div class="col-md-6"><label class="form-label">Nuev<?= $tipo === 'caja' ? 'a caja' : 'o tracto' ?> *</label>
          <select class="form-select" name="nuevo_id" required>
            <option value="">— Escoge —</option>
            <?php foreach (equipo_disponible($tipo, null) as $eq): ?>
            <option value="<?= e($eq['id']) ?>" <?= (int)($_POST['nuevo_id'] ?? 0) === (int)$eq['id'] ? 'selected' : '' ?>><?= e($eq['numero']) ?> — <?= e($eq['lugar']) ?><?= !empty($eq['en_usa']) ? ' (en USA)' : '' ?><?= e(equipo_aviso_falla($eq)) ?></option>
            <?php endforeach; ?>
          </select>
          <div class="form-text">Disponibles de cualquier lugar (unidad de apoyo).</div></div>
        <div class="col-md-6"><label class="form-label">Qué pasa con <?= $tipo === 'caja' ? 'la caja ' . e($v['caja']) : 'el tracto ' . e($v['tracto']) ?> *</label>
          <select class="form-select" name="destino_sale" required>
            <option value="taller" <?= ($_POST['destino_sale'] ?? 'taller') === 'taller' ? 'selected' : '' ?>>Entra a taller (León)</option>
            <?php foreach ($lugares as $lid => $lnom): ?><option value="<?= e($lid) ?>" <?= ($_POST['destino_sale'] ?? '') === (string)$lid ? 'selected' : '' ?>>Queda disponible en <?= e($lnom) ?></option><?php endforeach; ?>
          </select></div>
      <?php endif; ?>

      <div class="col-md-6"><label class="form-label">Dónde *</label><input class="form-control" name="donde" value="<?= $p('donde') ?>" maxlength="120" placeholder="Ej. HERMOSILLO, SON." required></div>
      <div class="col-md-6"><label class="form-label">Cuándo *</label><input type="datetime-local" class="form-control" name="cuando" value="<?= $p('cuando', date('Y-m-d\TH:i')) ?>" required></div>
      <div class="col-12"><label class="form-label">Por qué *</label><textarea class="form-control" name="porque" rows="2" maxlength="300" required><?= $p('porque') ?></textarea></div>
      <div class="col-12 d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="/viaje.php?id=<?= e($id) ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar cambio</button>
      </div>
    </form>
  </div>
</div>
<?php pie();
