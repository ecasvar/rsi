# Reglas de trabajo — SRI

Especificación: `docs/ESPECIFICACION.md` (leerla antes de cada fase).

## Forma de trabajar
- Todo en español sencillo. Antes de cada fase mostrar el plan y esperar visto bueno.
- Si algo es ambiguo o contradictorio, preguntar; no inventar.
- No hacer push ni subir nada a internet sin que el usuario lo pida.
- Al terminar cada fase: explicar qué se hizo y qué se probó.

## Tecnología
- PHP puro (sin PHPRunner) + MariaDB. PHP local: `D:\php85\php.exe`.
- MariaDB de PRUEBAS propia (propuesta puerto 3309). Nunca usar la base del servidor.
- No tocar NuFleet (3307/8080) ni flotilla (3308/8081, carpeta `D:\flotilla`).

## Seguridad (siempre)
- Nunca una variable directa en SQL: consultas preparadas (PDO).
- Salida a pantalla con `htmlspecialchars`.
- Contraseñas con `password_hash` (bcrypt). Ningún usuario sin contraseña.
- Protección CSRF en formularios y sesión segura.
- Ningún token, llave ni contraseña en el código ni en el repositorio: van en archivos privados fuera de la carpeta pública.

## Base de datos
- Scripts en `sql/` numerados (`001_...sql`), idempotentes; tabla `version_esquema`.
- Las bitácoras (estados, asignaciones de turno) no se editan ni borran desde la aplicación.
- Zona horaria America/Mexico_City; temperaturas en °F.
