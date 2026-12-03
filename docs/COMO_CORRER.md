# Cómo correr SRI en local (pruebas)

1. **Encender la base de pruebas** (puerto 3309). Se apaga si se reinicia la computadora:
   `D:\mariadb\bin\mariadbd.exe --defaults-file=D:\mariadb-sri\data\my.ini --console`
2. **Aplicar los scripts de la base** (sólo corre los que falten):
   `D:\php85\php.exe -c D:\rsi\config\php-dev.ini D:\rsi\sql\aplicar.php`
3. **(Sólo la primera vez) Datos ficticios y usuarios.** Las contraseñas se guardan fuera del proyecto:
   `D:\php85\php.exe -c D:\rsi\config\php-dev.ini D:\rsi\sql\pruebas\cargar_pruebas.php D:\mariadb-sri\usuarios_prueba.txt`
4. **Abrir el sistema:**
   `D:\php85\php.exe -c D:\rsi\config\php-dev.ini -S 127.0.0.1:8082 -t D:\rsi\public`
   y entrar a http://localhost:8082 (usuarios en `D:\mariadb-sri\usuarios_prueba.txt`).

## Pruebas automáticas
Reinician la base de pruebas (borran todo y la vuelven a cargar, conservando las contraseñas) y corren las 141 pruebas:

`D:\php85\php.exe -c D:\rsi\config\php-dev.ini D:\rsi\pruebas\correr_todas.php D:\mariadb-sri\credenciales.ini`

Sólo funcionan con `modo_pruebas` encendido y la base del puerto 3309. Al terminar, la base queda con viajes de ayer, hoy y mañana para revisar el tablero.

## Archivos privados (nunca en git ni en el servidor público)
- `config/config.local.php` (datos de la base)
- `D:\mariadb-sri\credenciales.ini` (contraseñas de la base de pruebas)
- `D:\mariadb-sri\usuarios_prueba.txt` (contraseñas de los usuarios de prueba)
