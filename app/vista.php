<?php
// Encabezado y pie comunes de las pantallas (Bootstrap local).
declare(strict_types=1);

function encabezado(string $titulo, ?array $usuario = null, string $activo = ''): void
{
    $menu = [
        'inicio'     => ['/', 'Inicio'],
        'viajes'     => ['/viajes.php', 'Viajes'],
        'fila'       => ['/fila.php', 'Fila de operadores'],
        'taller'     => ['/taller.php', 'Taller / USA'],
        'operadores' => ['/catalogo.php?c=operadores', 'Operadores'],
        'tractos'    => ['/catalogo.php?c=tractos', 'Tractos'],
        'cajas'      => ['/catalogo.php?c=cajas', 'Cajas'],
        'clientes'   => ['/catalogo.php?c=clientes', 'Clientes'],
    ];
    if (es_sysadmin($usuario)) {
        $menu['ajustes'] = ['/ajustes.php', 'Ajustes'];
    }
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($titulo) ?> — SRI</title>
<link href="/assets/bootstrap/bootstrap.min.css" rel="stylesheet">
<link href="/assets/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
<link href="/assets/sri.css" rel="stylesheet">
</head>
<body>
<nav class="navbar navbar-expand-md navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="/"><i class="bi bi-snow"></i> SRI</a>
    <?php if ($usuario): ?>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menu"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="menu">
      <ul class="navbar-nav me-auto">
        <?php foreach ($menu as $clave => [$url, $texto]): ?>
        <li class="nav-item"><a class="nav-link<?= $clave === $activo ? ' active' : '' ?>" href="<?= e($url) ?>"><?= e($texto) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if (es_sysadmin($usuario)): ?>
      <form method="post" action="/ajustes.php" class="d-flex align-items-center me-3">
        <?= csrf_campo() ?><input type="hidden" name="accion" value="patio">
        <input type="hidden" name="volver" value="<?= e($_SERVER['REQUEST_URI'] ?? '/') ?>">
        <span class="navbar-text text-warning me-2"><i class="bi bi-shield-lock"></i> sysadmin · trabajar como</span>
        <select name="patio_id" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
          <?php foreach ([1 => 'León', 2 => 'Tijuana'] as $pid => $pnom): ?>
          <option value="<?= e($pid) ?>" <?= (int)$usuario['patio_id'] === $pid ? 'selected' : '' ?>><?= e($pnom) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php else: ?>
      <span class="navbar-text text-white-50 me-3">
        Patio <b class="text-white"><?= e($usuario['patio']) ?></b> · <?= e($usuario['nombre']) ?>
      </span>
      <?php endif; ?>
      <form method="post" action="/salir.php" class="d-inline">
        <?= csrf_campo() ?>
        <button class="btn btn-sm btn-outline-light"><i class="bi bi-box-arrow-right"></i> Salir</button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</nav>
<main class="container-fluid py-3">
<?php
    $a = tomar_aviso();
    if ($a): ?>
  <div class="alert alert-<?= e($a['tipo']) ?> alert-dismissible fade show">
    <?= e($a['texto']) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif;
}

function pie(): void
{
    ?>
</main>
<script src="/assets/bootstrap/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
}
