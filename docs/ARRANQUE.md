# Plan de arranque de SRI

Cómo pasar del Excel al sistema sin que logística pierda el control ni haga trabajo de más.

## 1. Antes del arranque

1. **Práctica.** Orlando y Araceli usan el sistema de **pruebas** con un roll real hasta que lo manejen bien: capturar, liberar, cambios a medio viaje, taller, fallas y fila.
2. **Servidor.** Se sube el sistema al servidor (ver `SUBIR_AL_SERVIDOR.md`) con su base de datos propia.
3. **Usuarios.** Se crean con `sql/crear_usuario.php`; la contraseña se genera al azar y se guarda en un archivo **fuera** del proyecto:
   - Orlando (León, logística), Araceli (Tijuana, logística), y quien más lo vaya a usar.
   - **sysadmin**: usuario de ajustes para quien acompaña el arranque.
4. **Cargador del Excel.** Se adapta para leer el roll de León y de Tijuana de **cualquier día**.

## 2. La noche antes (el corte)

1. Al terminar el día, León y Tijuana mandan su Excel **tal como está**.
2. Se carga: operadores en su lugar y en el orden de la fila, los no disponibles, tractos y cajas por lugar, lo que está en taller, las cajas en USA, y los viajes por cargar y en camino (con cliente **ARRANQUE** si no se sabe).
3. Se revisa en el sistema y se corrige con el **sysadmin** lo que no cuadre.

## 3. Primeros días

- Logística trabaja **en el sistema y en el Excel** mientras agarra confianza.
- El **sysadmin** corrige al momento lo que no cuadre, por ejemplo "el Excel dice taller y Orlando dice que está en México".
- Una persona acompaña al 100 % los primeros días. Al final del día se revisa qué salió mal; lo que sea del sistema se arregla para el día siguiente.
- Cuando el sistema y el Excel cuadren varios días seguidos, **se deja el Excel**.

## 4. El usuario sysadmin

Entra por la misma dirección que todos. Arriba escoge **"trabajar como León / Tijuana"** y tiene el menú **Ajustes**:

| Pantalla | Qué hace |
|---|---|
| Ajustes → Fila de operadores | Cambiar lugar, hora de "libre desde" (su posición: una hora más temprana lo sube) y disponible / no disponible. |
| Ajustes → Tractos / Cajas | Cambiar lugar, meter o sacar del taller **sin motivo**, marcar o quitar "en USA". |
| Ajustes → Viaje en camino | Capturar un viaje que ya va en camino: operador, tracto y caja escogidos a mano, salida en el pasado, sin fila y sin mensaje. |
| Detalle del viaje → Ajuste sysadmin | Cambiar el operador, tracto o caja de un viaje sin trámites. El operador que sale regresa a su lugar en la fila. |

- Además puede hacer todo lo que hace logística (capturar, liberar, taller, fallas…).
- Al abrir un viaje del otro patio, cambia solo a ese patio.
- **No pide motivo.** Todo queda en las bitácoras con **"sysadmin"**. Las bitácoras no se pueden borrar: para "deshacer" se vuelve a cambiar.
- Los usuarios de logística **no** ven el menú Ajustes ni el cliente ARRANQUE.
- Lo único que lo detiene: un mismo operador, tracto o caja no puede ir en dos viajes a la vez. Lo que va en viaje se cambia desde el viaje.
