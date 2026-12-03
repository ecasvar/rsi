# Plan de la etapa 1 — SRI

Borrador para visto bueno (3 dic 2026). Se basa en `ESPECIFICACION.md` y `ANALISIS_EXCEL.md`.
Cada fase se muestra antes de empezar y se explica al terminar qué se hizo y qué se probó.

## Lo que queda pendiente y cómo se maneja mientras tanto

| Pendiente | Mientras contestan |
|---|---|
| Trasbordo de caja cargada por falla | Se programa la regla actual (caja cargada no se cambia). Si dicen que sí se permite, se agrega como opción en "cambio a medio viaje", con motivo obligatorio. |
| Regreso en vacío (operador, sólo tracto, destino) | Esta parte va en la **fase 5**, al final, para dar tiempo a la respuesta. |

## Fases

### Fase 0 — Preparar el entorno
- MariaDB de pruebas propia en el **puerto 3309**, sin tocar NuFleet (3307) ni flotilla (3308).
- Carpetas: `public/` (lo que se ve en el navegador), `app/` (código), `sql/` (scripts numerados), `config/` (contraseñas, fuera de la carpeta pública).
- Bootstrap 5 en **archivos locales**.
- Servidor PHP local con `D:\php85\php.exe` para probar.
- **Prueba:** abre una página de "hola" conectada a la base.

### Fase 1 — Base de datos, usuarios y catálogos
- Scripts `sql/001_...` en adelante, que se pueden correr varias veces sin dañar nada, y tabla `version_esquema`.
- **Usuarios:** Orlando (León + México) y el de Tijuana. Inicio de sesión con contraseña (bcrypt), sesión segura y CSRF.
- **Lugares:** León, México, Tijuana y Culiacán, y qué patio manda cada uno.
- **Operadores:** nombre, celular y lugar donde están. Ficticios para pruebas.
- **Tractos:** número económico.
- **Cajas:** número, tamaño (**53 por default**, 48 opcional) y placa.
- **Prueba:** entrar con usuario, dar de alta, editar y listar en cada catálogo. Un usuario no puede entrar sin contraseña.

### Fase 2 — Fila de operadores
- Una fila por patio que manda: León (León + México) y Tijuana (Tijuana + Culiacán + Los Mochis).
- **No disponibles** (vacaciones, incapacidad, enfermedad, permiso) con fecha de regreso: se saltan.
- El día de regreso aparecen como **"por confirmar regreso"**, con un botón "Ya se reportó" y conservan su lugar.
- **Bitácora de asignaciones** que no se edita ni se borra.
- **Prueba:** armar una fila, poner a alguien de vacaciones, ver que se lo salta y que regresa a su lugar.

### Fase 3 — Viajes de León
- **Alta de viaje:** fecha y hora de carga, cliente, lugar de carga (texto), destino (texto), "la caja sigue a USA", patio donde se reporta, orden, temperatura en °F o SECO, llegada estimada y maniobras (texto opcional).
- **Patio de salida** (León o México): define de dónde salen operador, tracto y caja.
- **Operador:** sale **fijo** (el primero de la fila que esté en el patio de salida), se muestra como etiqueta y se ven los próximos 3. También se puede guardar **sin operador** y asignarlo después.
- **Tracto y caja:** sólo los disponibles. Quedan **apartados** desde que se captura.
- **Estado automático por hora:** "por cargar" y luego "cargando / en viaje".
- **Reprogramar** (conserva el viaje) y **cancelar** (el operador regresa a su lugar), los dos con motivo en la bitácora.
- Al capturar el **primer viaje** de un patio se **cierra solo el acomodo inicial** de su fila.
- **Bitácora de asignaciones**: a quién le tocaba (primero de toda la fila), a quién se le dio y a quién se saltó y por qué.
- **Botón de WhatsApp** que abre el chat con el mensaje ya escrito, y botón de copiar.
- **Prueba:** capturar viajes, ver que el operador sea el que toca, que no se pueda repetir tracto o caja, cancelar y reprogramar, y abrir WhatsApp con el texto.

### Fase 4 — Liberar y cambios a medio viaje
- **Liberar:** el operador se forma al final de la fila del patio donde se reporta, o queda no disponible si pidió algo. Tracto y caja quedan libres ahí. Si la caja sigue a USA, sólo quedan libres tracto y operador.
- **Cambio a medio viaje:**
  - Operador: logística lo escoge libre.
  - Tracto: el descompuesto puede mandarse a taller.
  - Caja: sólo si va vacía.
  - Todo queda en bitácora con dónde, cuándo y por qué.
- **Prueba:** liberar viajes nacionales y a USA, y hacer cambios.

### Fase 5 — Viajes de Tijuana
- Tijuana captura sus viajes al sur: la caja llega cargada de USA y Tijuana le pone tracto y operador. Lleva **patio donde se reporta** (León o México). Puede ir sin operador.
- **Regresos en vacío** a León, según lo que contesten.
- León lo ve en **"por llegar"**, y Tijuana ve en su "por llegar" lo que manda León.
- **Prueba:** un viaje completo León → Tijuana → León con los dos usuarios.

### Fase 6 — Taller
- Mandar un tracto o una caja a taller (sólo en León) con su motivo, y sacarlo.
- Mientras está en taller no aparece como disponible.
- **Prueba:** una unidad en taller no se puede escoger en ningún viaje.

### Fase 7 — Tablero
- Contadores, viajes por cargar, en viaje (con resaltado de los que **pasaron su llegada estimada**), por llegar, disponibles por lugar, comprometidos, en taller y siguiente en turno.
- Como en la maqueta, ajustado a las columnas del Excel.
- **Prueba:** revisar el tablero con datos de prueba de varios días.

### Fase 8 — Revisión final
- Repaso de seguridad: consultas preparadas, `htmlspecialchars`, CSRF y contraseñas.
- Probar con logística (Orlando y Tijuana) con datos ficticios.
- Ajustes que pidan.
- Nada se sube al servidor hasta que tú lo digas.
