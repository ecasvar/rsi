<?php
// Lista de viajes del patio: por cargar, en viaje y lo que va a llegar del otro patio.
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';
require_once __DIR__ . '/../app/lista_viajes.php';

$u = requerir_login();
$patioId = (int)$u['patio_id'];

$porCargar = [];
$enViaje = [];
foreach (viajes_activos_patio($patioId) as $v) {
    if (viaje_estado($v) === 'por_cargar') {
        $porCargar[] = $v;
    } else {
        $enViaje[] = $v;
    }
}
$porLlegar = viajes_por_llegar($patioId);

encabezado('Viajes', $u, 'viajes');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <h1 class="h4 mb-0">Viajes — <?= e($u['patio']) ?></h1>
  <a class="btn btn-primary" href="/viaje_form.php"><i class="bi bi-plus-lg"></i> Nuevo viaje</a>
  <?php if ($patioId === PATIO_TIJUANA): ?><a class="btn btn-outline-secondary" href="/viaje_vacio.php"><i class="bi bi-arrow-return-left"></i> Regreso en vacío</a><?php endif; ?>
</div>

<div class="card mb-3" id="por-cargar">
  <div class="card-header"><span class="badge e-porcargar me-2"><?= count($porCargar) ?></span> Por cargar</div>
  <?php tabla_viajes($porCargar); ?>
</div>
<div class="card mb-3" id="en-viaje">
  <div class="card-header"><span class="badge e-enviaje me-2"><?= count($enViaje) ?></span> Cargando / en viaje <small class="text-muted fw-normal">— sólo se liberan a mano</small></div>
  <?php tabla_viajes($enViaje); ?>
</div>
<div class="card mb-3" id="por-llegar">
  <div class="card-header"><span class="badge text-bg-info me-2"><?= count($porLlegar) ?></span> Por llegar a <?= e($u['patio']) ?> <small class="text-muted fw-normal">— viajes del otro patio que se reportan aquí</small></div>
  <?php tabla_viajes($porLlegar, true); ?>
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
</script>
<?php pie();
