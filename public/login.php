<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';
require __DIR__ . '/../app/vista.php';

if (usuario_actual()) {
    redirigir('/');
}

$error = '';
$usuario = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verificar();
    $usuario = (string)($_POST['usuario'] ?? '');
    $contrasena = (string)($_POST['contrasena'] ?? '');
    if (trim($usuario) === '' || $contrasena === '') {
        $error = 'Escribe usuario y contraseña.';
    } else {
        [$ok, $error] = intentar_login($usuario, $contrasena, $_SERVER['REMOTE_ADDR'] ?? '');
        if ($ok) {
            redirigir('/');
        }
    }
}
$avisoInactividad = $_SESSION['aviso'] ?? '';
unset($_SESSION['aviso']);

encabezado('Entrar');
?>
<div class="login-caja">
  <div class="card shadow-sm">
    <div class="card-header"><i class="bi bi-person-lock"></i> Entrar a SRI</div>
    <div class="card-body">
      <?php if ($avisoInactividad): ?><div class="alert alert-info py-2"><?= e($avisoInactividad) ?></div><?php endif; ?>
      <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>
      <form method="post" autocomplete="on">
        <?= csrf_campo() ?>
        <div class="mb-3">
          <label class="form-label" for="usuario">Usuario</label>
          <input class="form-control" id="usuario" name="usuario" value="<?= e($usuario) ?>" maxlength="40" required autofocus autocomplete="username">
        </div>
        <div class="mb-3">
          <label class="form-label" for="contrasena">Contraseña</label>
          <input class="form-control" id="contrasena" name="contrasena" type="password" required autocomplete="current-password">
        </div>
        <button class="btn btn-primary w-100">Entrar</button>
      </form>
    </div>
  </div>
</div>
<?php pie();
