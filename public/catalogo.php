<?php
// Lista de un catálogo: ?c=operadores|tractos|cajas|clientes [&todos=1] [&inactivos=1] [&q=texto]
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/catalogos.php';

$u = requerir_login();
$clave = (string)($_GET['c'] ?? '');
$def = catalogo_def($clave);

$verTodos = $def['por_patio'] && !empty($_GET['todos']);
$verInactivos = !empty($_GET['inactivos']);
$q = trim((string)($_GET['q'] ?? ''));

$where = [];
$params = [];
if (!$verInactivos) {
    $where[] = 't.activo = 1';
}
if ($def['tabla'] === 'clientes' && !es_sysadmin($u)) {
    $where[] = 't.oculto = 0';   // ARRANQUE y otros clientes internos
}
if ($def['por_patio'] && !$verTodos) {
    $where[] = 'l.patio_id = ?';
    $params[] = $u['patio_id'];
}
if ($q !== '') {
    $buscar = [];
    foreach ($def['campos'] as $campo => $c) {
        if ($c['tipo'] === 'texto' || $c['tipo'] === 'celular') {
            $buscar[] = "t.$campo LIKE ?";
            $params[] = '%' . $q . '%';
        }
    }
    $where[] = '(' . implode(' OR ', $buscar) . ')';
}

$join = $def['por_patio'] ? 'JOIN lugares l ON l.id = t.lugar_id' : '';
$selLugar = $def['por_patio'] ? ', l.nombre AS lugar, l.patio_id' : '';
$sql = "SELECT t.* $selLugar FROM {$def['tabla']} t $join"
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . " ORDER BY t.activo DESC, {$def['orden']}";
$st = db()->prepare($sql);
$st->execute($params);
$filas = $st->fetchAll();

encabezado($def['titulo'], $u, $clave);
?>
<div class="card">
  <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
    <span><i class="bi <?= e($def['icono']) ?>"></i> <?= e($def['titulo']) ?>
      <?php if ($def['por_patio']): ?><small class="text-muted fw-normal">— <?= $verTodos ? 'todos los patios' : 'patio ' . e($u['patio']) ?></small><?php endif; ?>
    </span>
    <a class="btn btn-sm btn-primary" href="/catalogo_editar.php?c=<?= e($clave) ?>"><i class="bi bi-plus-lg"></i> <?= e($def['nuevo']) ?></a>
  </div>
  <div class="card-body border-bottom py-2">
    <form class="row g-2 align-items-center" method="get">
      <input type="hidden" name="c" value="<?= e($clave) ?>">
      <div class="col-auto"><input class="form-control form-control-sm" name="q" value="<?= e($q) ?>" placeholder="Buscar…"></div>
      <?php if ($def['por_patio']): ?>
      <div class="col-auto form-check ms-2">
        <input class="form-check-input" type="checkbox" name="todos" value="1" id="todos" <?= $verTodos ? 'checked' : '' ?> onchange="this.form.submit()">
        <label class="form-check-label" for="todos">Ver también otros patios</label>
      </div>
      <?php endif; ?>
      <div class="col-auto form-check ms-2">
        <input class="form-check-input" type="checkbox" name="inactivos" value="1" id="inactivos" <?= $verInactivos ? 'checked' : '' ?> onchange="this.form.submit()">
        <label class="form-check-label" for="inactivos">Ver inactivos</label>
      </div>
      <div class="col-auto"><button class="btn btn-sm btn-outline-secondary">Buscar</button></div>
    </form>
  </div>
  <div class="table-responsive">
  <table class="table table-hover align-middle mb-0">
    <thead class="table-light"><tr>
      <?php foreach ($def['campos'] as $campo => $c): if ($c['tipo'] === 'lugar') continue; ?>
      <th><?= e(preg_replace('/\s*\(.*\)$/', '', $c['etiqueta'])) ?></th>
      <?php endforeach; ?>
      <?php if ($def['por_patio']): ?><th>Lugar</th><?php endif; ?>
      <th>Estado</th><th></th>
    </tr></thead>
    <tbody>
    <?php if (!$filas): ?>
      <tr><td colspan="9" class="text-center text-muted py-4">No hay registros.</td></tr>
    <?php endif; ?>
    <?php foreach ($filas as $f):
        $editable = !$def['por_patio'] || (int)$f['patio_id'] === (int)$u['patio_id']; ?>
      <tr class="<?= $f['activo'] ? '' : 'fila-inactiva' ?>">
        <?php foreach ($def['campos'] as $campo => $c): if ($c['tipo'] === 'lugar') continue; ?>
        <td class="<?= $campo === 'numero' ? 'num fw-semibold' : '' ?>">
          <?= $c['tipo'] === 'opcion' ? e($c['opciones'][$f[$campo]] ?? $f[$campo]) : e($f[$campo]) ?>
        </td>
        <?php endforeach; ?>
        <?php if ($def['por_patio']): ?><td><?= e($f['lugar']) ?></td><?php endif; ?>
        <td><?= $f['activo'] ? '<span class="badge text-bg-success">Activo</span>' : '<span class="badge text-bg-secondary">Inactivo</span>' ?></td>
        <td class="text-end">
          <?php if ($editable): ?>
          <a class="btn btn-sm btn-outline-secondary" href="/catalogo_editar.php?c=<?= e($clave) ?>&id=<?= e($f['id']) ?>"><i class="bi bi-pencil"></i> Editar</a>
          <?php else: ?>
          <small class="text-muted">otro patio</small>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="card-footer small text-muted"><?= count($filas) ?> registro(s)</div>
</div>
<?php pie();
