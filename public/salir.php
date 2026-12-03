<?php
declare(strict_types=1);
require __DIR__ . '/../app/inicio.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('/');
}
csrf_verificar();
cerrar_sesion();
redirigir('/login.php');
