<?php
// Alta y edición de un registro de catálogo: ?c=...&id=... (sin id = alta)
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/catalogos.php';
require_once __DIR__ . '/../app/fila.php';

$u = requerir_login();
$clave = (string)($_GET['c'] ?? '');
$def = catalogo_def($clave);
$id = isset($_GET['id']) ? (int)$_GET['id'] : null;

// Registro actual (si es edición) y revisión de que pertenezca al patio del usuario.
$registro = null;
if ($id !== null) {
    $join = $def['por_patio'] ? 'JOIN lugares l ON l.id = t.lugar_id' : '';
    $sel = $def['por_patio'] ? ', l.patio_id' : '';
    $st = db()->prepare("SELECT t.* $sel FROM {$def['tabla']} t $join WHERE t.id = ?");
    $st->execute([$id]);
    $registro = $st->fetch();
    if (!$registro) {
        http_response_code(404);
        exit('Registro no encontrado.');
    }
    if (!empty($registro['oculto']) && !es_sysadmin($u)) {
        http_response_code(404);
        exit('Registro no encontrado.');
    }
    if ($def['por_patio'] && (int)$registro['patio_id'] !== (int)$u['patio_id']) {
        http_response_code(403);
        exit('Este registro es de otro patio; sólo ese patio lo puede editar.');
    }
}

$valores = [];
foreach ($def['campos'] as $campo => $c) {
    $valores[$campo] = $registro[$campo] ?? ($c['default'] ?? '');
}
$activo = $registro ? (int)$registro['activo'] : 1;
$errores = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    [$valores, $errores] = catalogo_validar($def, $_POST, (int)$u['patio_id'], $id);
    $activo = !empty($_POST['activo']) ? 1 : 0;
    if ($registro === null) {
        $activo = 1;
    }

    if (!$errores) {
        $campos = array_keys($valores);
        try {
            if ($registro === null) {
                $sql = "INSERT INTO {$def['tabla']} (" . implode(', ', $campos) . ') VALUES (' . implode(', ', array_fill(0, count($campos), '?')) . ')';
                db()->prepare($sql)->execute(array_values($valores));
                if ($clave === 'operadores') {
                    // Operador nuevo: se forma al final de la fila (formado_en = ahora, por default).
                    bitacora_fila((int)db()->lastInsertId(), 'alta', 'Alta: se forma al final de la fila', (int)$valores['lugar_id'], (int)$u['id']);
                }
                aviso('Registro dado de alta.');
            } else {
                $sets = implode(', ', array_map(fn($c) => "$c = ?", $campos));
                db()->beginTransaction();
                db()->prepare("UPDATE {$def['tabla']} SET $sets, activo = ? WHERE id = ?")
                    ->execute([...array_values($valores), $activo, $id]);
                if ($clave === 'operadores' && $activo !== (int)$registro['activo']) {
                    if ($activo === 1) {
                        // Al reactivarlo se forma al final de la fila.
                        db()->prepare("UPDATE operadores SET formado_en = NOW(6) WHERE id = ? AND estado <> 'en_viaje'")->execute([$id]);
                        bitacora_fila($id, 'reactivado', 'Reactivado: se forma al final de la fila', (int)$valores['lugar_id'], (int)$u['id']);
                    } else {
                        bitacora_fila($id, 'baja', 'Inactivado (sale de la fila)', (int)$valores['lugar_id'], (int)$u['id']);
                    }
                }
                db()->commit();
                aviso('Cambios guardados.');
            }
            redirigir('/catalogo.php?c=' . urlencode($clave));
        } catch (PDOException $ex) {
            if (db()->inTransaction()) {
                db()->rollBack();
            }
            if ($ex->getCode() === '23000') {
                $errores['_'] = 'Ya existe un registro con esos datos.';
            } else {
                throw $ex;
            }
        }
    }
}

$lugares = lugares_del_patio((int)$u['patio_id']);
$titulo = $registro ? 'Editar ' . $def['singular'] : $def['nuevo'];
encabezado($titulo, $u, $clave);
?>
<div class="card mx-auto" style="max-width:640px">
  <div class="card-header"><i class="bi <?= e($def['icono']) ?>"></i> <?= e(ucfirst($titulo)) ?></div>
  <div class="card-body">
    <?php if (isset($errores['_'])): ?><div class="alert alert-danger py-2"><?= e($errores['_']) ?></div><?php endif; ?>
    <form method="post" novalidate>
      <?= csrf_campo() ?>
      <?php foreach ($def['campos'] as $campo => $c):
          $err = $errores[$campo] ?? null;
          $clase = $err ? ' is-invalid' : ''; ?>
      <div class="mb-3">
        <label class="form-label" for="<?= e($campo) ?>"><?= e($c['etiqueta']) ?><?= ($c['requerido'] ?? false) ? ' <span class="text-danger">*</span>' : '' ?></label>
        <?php if ($c['tipo'] === 'lugar'): ?>
          <select class="form-select<?= $clase ?>" id="<?= e($campo) ?>" name="<?= e($campo) ?>">
            <option value="">— Escoge —</option>
            <?php foreach ($lugares as $lid => $lnom): ?>
            <option value="<?= e($lid) ?>" <?= (int)$valores[$campo] === (int)$lid ? 'selected' : '' ?>><?= e($lnom) ?></option>
            <?php endforeach; ?>
          </select>
        <?php elseif ($c['tipo'] === 'opcion'): ?>
          <select class="form-select<?= $clase ?>" id="<?= e($campo) ?>" name="<?= e($campo) ?>">
            <?php foreach ($c['opciones'] as $ov => $ot): ?>
            <option value="<?= e($ov) ?>" <?= (string)$valores[$campo] === (string)$ov ? 'selected' : '' ?>><?= e($ot) ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <input class="form-control<?= $clase ?>" id="<?= e($campo) ?>" name="<?= e($campo) ?>"
                 value="<?= e($valores[$campo]) ?>"
                 <?= $c['tipo'] === 'celular' ? 'inputmode="numeric" maxlength="14"' : 'maxlength="' . e($c['max']) . '"' ?>>
        <?php endif; ?>
        <?php if ($err): ?><div class="invalid-feedback"><?= e($err) ?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>

      <?php if ($registro): ?>
      <div class="form-check mb-3">
        <input class="form-check-input" type="checkbox" name="activo" value="1" id="activo" <?= $activo ? 'checked' : '' ?>>
        <label class="form-check-label" for="activo">Activo</label>
        <div class="form-text">Si ya no se usa, quítale la palomita. No se borra, para no perder su historial.</div>
      </div>
      <?php endif; ?>

      <div class="d-flex justify-content-end gap-2">
        <a class="btn btn-outline-secondary" href="/catalogo.php?c=<?= e($clave) ?>">Cancelar</a>
        <button class="btn btn-primary">Guardar</button>
      </div>
    </form>
  </div>
</div>
<?php pie();
