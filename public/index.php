<?php
// Inicio: tablero del patio.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/lista_viajes.php';
require_once __DIR__ . '/../app/tablero.php';

$u = requerir_login();
$patioId = (int)$u['patio_id'];
$t = tablero_datos($patioId);

$contadores = [
    ['Por cargar', count($t['por_cargar']), $t['por_cargar_hm'] . ' hoy y mañana', 'e-porcargar', '/viajes.php#por-cargar'],
    ['En viaje', count($t['en_viaje']), 'cargando / en camino', 'e-enviaje', '/viajes.php#en-viaje'],
    ['Atrasados', count($t['atrasados']), 'pasó su llegada: revisar GPS', 'e-atrasado', '#atrasados'],
    ['Por llegar', count($t['por_llegar']), 'del otro patio', 'text-bg-info', '/viajes.php#por-llegar'],
    ['Operadores', $t['op_disponibles'], $t['op_no_disp'] . ' no disponibles', 'e-disponible', '/fila.php'],
    ['En taller', count($t['taller']), count($t['en_usa']) . ' cajas en USA', 'e-taller', '/taller.php'],
];
$lista = fn(array $xs) => $xs ? e(implode(', ', $xs)) : '<span class="text-muted">—</span>';

encabezado('Tablero', $u, 'inicio');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
  <h1 class="h4 mb-0">Tablero — <?= e($u['patio']) ?></h1>
  <div class="d-flex gap-2 align-items-center">
    <small class="text-muted">Actualizado <?= e(date('H:i')) ?> · se recarga cada 2 min</small>
    <a class="btn btn-primary" href="/viaje_form.php"><i class="bi bi-plus-lg"></i> Nuevo viaje</a>
  </div>
</div>

<div class="row g-2 mb-3">
  <?php foreach ($contadores as [$tit, $n, $sub, $clase, $url]): ?>
  <div class="col-6 col-md-4 col-xl-2">
    <a class="card h-100 text-decoration-none" href="<?= e($url) ?>">
      <div class="card-body py-2">
        <div class="d-flex justify-content-between align-items-center"><span class="text-body"><?= e($tit) ?></span><span class="badge <?= e($clase) ?> fs-6 num"><?= e($n) ?></span></div>
        <small class="text-muted"><?= e($sub) ?></small>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<?php if ($t['atrasados']): ?>
<div class="card mb-3 border-warning" id="atrasados">
  <div class="card-header bg-warning-subtle"><i class="bi bi-exclamation-triangle"></i> Atrasados — ya pasó su llegada estimada y no se han liberado</div>
  <?php tabla_viajes($t['atrasados'], false, true); ?>
</div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-xl-8">
    <div class="card mb-3">
      <div class="card-header"><span class="badge e-porcargar me-2"><?= count($t['por_cargar']) ?></span> Por cargar</div>
      <?php tabla_viajes($t['por_cargar'], false, true); ?>
    </div>
    <div class="card mb-3">
      <div class="card-header"><span class="badge e-enviaje me-2"><?= count($t['en_viaje']) ?></span> En viaje</div>
      <?php tabla_viajes($t['en_viaje'], false, true); ?>
    </div>
    <div class="card mb-3">
      <div class="card-header"><span class="badge text-bg-info me-2"><?= count($t['por_llegar']) ?></span> Por llegar a <?= e($u['patio']) ?></div>
      <?php tabla_viajes($t['por_llegar'], true, true); ?>
    </div>
  </div>

  <div class="col-xl-4">
    <?php if ($t['fallas']): ?>
    <div class="card mb-3 border-warning">
      <div class="card-header bg-warning-subtle d-flex justify-content-between"><span><i class="bi bi-wrench-adjustable"></i> <b><?= count($t['fallas']) ?></b> falla(s) por revisar en tu patio</span><a href="/taller.php#fallas">Ver</a></div>
      <ul class="list-group list-group-flush small">
        <?php foreach ($t['fallas'] as $f): ?>
        <li class="list-group-item"><span class="badge <?= e(NIVELES_FALLA[$f['nivel']][2]) ?>"><?= e(NIVELES_FALLA[$f['nivel']][0]) ?></span>
          <b><?= e(falla_texto_corto($f['tipo'], (string)$f['numero'])) ?></b>: <?= e($f['descripcion']) ?>
          <?php if ($f['estado'] === 'no_apta'): ?><span class="badge text-bg-danger">NO APTO</span><?php endif; ?>
          <span class="text-muted">— <?= $f['viaje_activo_id'] ? 'va en viaje' : 'en ' . e($f['lugar_equipo']) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-people"></i> Siguiente en turno</div>
      <ul class="list-group list-group-flush">
        <?php foreach ($t['siguientes'] as $lugar => $ops): ?>
        <li class="list-group-item"><b><?= e($lugar) ?>:</b>
          <?php if (!$ops): ?><span class="text-danger">nadie disponible</span><?php endif; ?>
          <?php foreach ($ops as $i => $o): ?><span class="badge <?= $i === 0 ? 'text-bg-primary' : 'text-bg-light border' ?> me-1"><?= e(($i + 1) . '. ' . $o['nombre']) ?></span><?php endforeach; ?>
        </li>
        <?php endforeach; ?>
        <?php foreach ($t['por_confirmar'] as $f): ?>
        <li class="list-group-item list-group-item-warning d-flex justify-content-between align-items-center">
          <span><?= e($f['nombre']) ?> <small>— <?= e(fila_estado_texto($f)) ?></small></span>
          <form method="post" action="/fila.php"><?= csrf_campo() ?><input type="hidden" name="accion" value="confirmar"><input type="hidden" name="volver" value="inicio">
            <input type="hidden" name="operador_id" value="<?= e($f['id']) ?>"><button class="btn btn-sm btn-success">Ya se reportó</button></form>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-geo-alt"></i> Disponibles por lugar</div>
      <div class="table-responsive"><table class="table table-sm mb-0 small">
        <thead class="table-light"><tr><th>Lugar</th><th>Oper.</th><th>Tractos</th><th>Cajas</th></tr></thead>
        <tbody>
        <?php foreach ($t['por_lugar'] as $l): ?>
          <tr><td><b><?= e($l['lugar']) ?></b></td>
            <td class="num" title="<?= e(implode(', ', $l['operadores'])) ?>"><?= e(count($l['operadores'])) ?></td>
            <td class="num"><?= $lista($l['tractos']) ?></td>
            <td class="num"><?= $lista($l['cajas']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span class="badge e-comprometido me-2"><?= count($t['comprometido']) ?></span> Comprometido <small class="text-muted fw-normal">— apartado en viajes por cargar</small></div>
      <ul class="list-group list-group-flush small">
        <?php if (!$t['comprometido']): ?><li class="list-group-item text-muted">Nada apartado.</li><?php endif; ?>
        <?php foreach ($t['comprometido'] as $v): ?>
        <li class="list-group-item"><a href="/viaje.php?id=<?= e($v['id']) ?>"><?= e(viaje_folio($v)) ?></a>
          <?= e(date('d/m H:i', strtotime($v['fecha_carga']))) ?> · <?= e($v['lugar_salida']) ?> ·
          Tracto <?= e($v['tracto'] ?? 'pendiente') ?> · Caja <?= e($v['caja'] ?? '—') ?></li>
        <?php endforeach; ?>
      </ul>
    </div>

    <div class="card mb-3">
      <div class="card-header"><span class="badge e-taller me-2"><?= count($t['taller']) ?></span> Taller <span class="badge text-bg-info ms-3 me-2"><?= count($t['en_usa']) ?></span> En USA</div>
      <ul class="list-group list-group-flush small">
        <?php foreach ($t['taller'] as $x): ?><li class="list-group-item"><?= e(ucfirst($x['tipo']) . ' ' . $x['numero']) ?> — <?= e($x['motivo']) ?></li><?php endforeach; ?>
        <?php if ($t['en_usa']): ?><li class="list-group-item">Cajas en USA: <?= $lista(array_column($t['en_usa'], 'numero')) ?></li><?php endif; ?>
        <?php if (!$t['taller'] && !$t['en_usa']): ?><li class="list-group-item text-muted">Nada en taller ni en USA.</li><?php endif; ?>
      </ul>
    </div>
  </div>
</div>

<script>
document.querySelectorAll('[data-copiar]').forEach(function (b) {
  b.addEventListener('click', function () {
    navigator.clipboard.writeText(b.dataset.copiar).then(function () {
      b.innerHTML = '<i class="bi bi-check2"></i>';
      setTimeout(function () { b.innerHTML = '<i class="bi bi-clipboard"></i>'; }, 1500);
    });
  });
});
// Se recarga cada 2 minutos, salvo que haya un modal abierto o se esté escribiendo.
setInterval(function () {
  if (!document.querySelector('.modal.show') && !['INPUT', 'TEXTAREA', 'SELECT'].includes((document.activeElement || {}).tagName)) {
    location.reload();
  }
}, 120000);
</script>
<?php pie();
