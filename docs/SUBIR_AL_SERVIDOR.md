# Lista para subir SRI al servidor (NO hacer sin el visto bueno del dueño)

1. **Base de datos nueva** sólo para SRI (no tocar NuFleet ni flotilla). Usuario propio con permisos sólo sobre esa base (SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, TRIGGER) y contraseña larga al azar.
2. Correr `sql/aplicar.php` en el servidor. **No** correr nada de `sql/pruebas/` ni de `pruebas/`.
3. **Archivo privado** `config/config.local.php` con los datos de esa base, `modo_pruebas => false`. Fuera de la carpeta pública y sin permiso de lectura para otros usuarios del sistema.
4. El sitio web debe apuntar **sólo a `public/`** (app, config, sql, pruebas y docs no se ven desde internet).
5. **HTTPS obligatorio** (la cookie de sesión se vuelve "segura" sola con HTTPS).
6. PHP 8.3 o más nuevo con `pdo_mysql`; `display_errors = Off` y errores a un log privado.
7. **Usuarios reales**: crear a Orlando y Araceli con contraseña nueva (no las de prueba). Sin usuarios de prueba.
8. **Catálogos reales**: operadores (con celular a 10 dígitos), tractos, cajas y clientes. Armar el **acomodo inicial** de cada fila antes del primer viaje.
9. **Respaldos** diarios de la base (y probar una vez que el respaldo se puede restaurar).
10. Zona horaria del servidor y de MariaDB: America/Mexico_City.
11. Revisión final contigo antes de abrir el sistema a logística.
