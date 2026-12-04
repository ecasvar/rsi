# Guía de uso de SRI — logística

Cada patio entra con su propio usuario (León: Orlando; Tijuana: Araceli). Lo que hace cada quien queda en la bitácora con su nombre.

## Inicio (tablero)
- Arriba, los contadores: **por cargar, en viaje, atrasados, por llegar, operadores y taller**. Al darles clic llevan a su lista.
- **Atrasados** (amarillo): ya pasó su llegada estimada y no se han liberado → revisar el GPS.
- **Siguiente en turno**: los próximos 3 de cada lugar. Si alguien regresa hoy de vacaciones o permiso, sale con el botón **"Ya se reportó"**.
- **Disponibles por lugar**, **comprometido** (apartado en viajes por cargar), **taller** y **cajas en USA**.
- Se actualiza solo cada 2 minutos.

## Capturar un viaje (Viajes → Nuevo viaje)
1. Escoge **de dónde sale** (León o México; en Tijuana: Tijuana, Culiacán o Los Mochis). Eso decide qué operador, tractos y cajas aparecen.
2. Llena fecha de carga, cliente, lugar de carga, destino y **dónde se reporta**.
3. Temperatura en °F o marca **SECO**.
4. El **operador** sale solo: es el siguiente de la fila de ese lugar (no se cambia). Si no hay, guarda **sin operador** y asígnalo después.
5. **Caja** obligatoria; **tracto** puede quedar pendiente.
6. **Guardar y enviar por WhatsApp** abre WhatsApp con el mensaje listo para el operador.

Si la caja **sigue a USA** (viajes de León que se reportan en Tijuana), marca la casilla: al liberar, la caja queda en Tijuana como "En USA".

## Ícono de WhatsApp en las listas
En por cargar, en viaje, atrasados, **por llegar** y el tablero, el ícono verde **sólo abre la conversación** con el operador, sin mensaje, para platicar con él (por ejemplo, al que viene llegando: "¿por dónde vienes? Primero carga gas para dejarle la unidad llena a quien se la lleva"). Sale si el operador tiene celular capturado.

## Mientras está por cargar
- **Corregir datos**, **Reprogramar** (conserva operador y equipo) o **Cancelar** (el operador regresa a su lugar en la fila).

## Ya cargado / en viaje
- En el detalle del viaje, **"Preguntar cómo va"** abre WhatsApp con *"Hola …, ¿cómo vas? ¿Dónde te encuentras?"* (lo puedes cambiar antes de enviar). Los datos del viaje siguen ahí con "Copiar mensaje" por si hay que reenviarlos.
- **Cambio a medio viaje**: de operador, tracto o caja. Siempre pide **dónde, cuándo y por qué**.
  - Operador: escoges al reemplazo; el que sale queda no disponible en el lugar que digas.
  - Tracto o caja: el que sale va a taller o queda disponible en un lugar.
  - Caja: indica si va **vacía** o si se hace **trasbordo** de la carga.
- **Llegada estimada**: se puede cambiar en cualquier momento.

## Liberar
Lo puede liberar el patio que lo capturó o el que lo recibe. Indica si el operador pidió algo (vacaciones, permiso…).
- El operador se forma **al final de la fila** del lugar donde se reportó.
- Tracto y caja quedan disponibles ahí (o la caja "En USA" si sigue a USA).

## Tijuana
- Captura sus viajes al sur; se reportan en **León o México**. Las cajas que regresan de USA aparecen marcadas.
- **Regreso en vacío** (botón en Viajes): sin cliente ni carga; el operador es el siguiente de la fila; tracto obligatorio, caja opcional.
- En **Taller / USA**, si una caja de USA regresa vacía: botón **"Regresó vacía"**.

## Fila de operadores
- Marcar **no disponible** (vacaciones, incapacidad, enfermedad, permiso) con o sin fecha de regreso: conserva su lugar y se lo salta.
- El día de regreso aparece como **"por confirmar regreso"** hasta darle **"Ya se reportó"**.

## Taller / USA
- **Mandar a taller** un tracto o caja que no va en viaje (si va en viaje, usa el cambio a medio viaje). Mientras está en taller no aparece en ningún lado.
- **Sacar de taller**: queda disponible en León.

## Reportar falla
- En el detalle del viaje, recuadro **Fallas del tracto y la caja** → **Reportar falla**. Escoge tracto o caja, qué tiene y el nivel. **Sólo avisa**: el viaje sigue igual.
- **Baja** (seguro de puerta): se sigue usando; se arregla en León.
- **Media** (luz trasera, espejo): se sigue usando; la revisa el patio donde termina el viaje.
- **Alta** (llanta tronada, golpe): queda **NO APTA**. Termina su viaje; al liberar, si llega a León entra directo a taller; si llega a otro lugar, queda ahí sin poder usarse hasta que la revisen.
- Una unidad parada se reporta en **Taller / USA** → **Reportar falla**.
- En **Taller / USA → Fallas por revisar** (y en el tablero): **Arreglada** (escribe qué se hizo), **No apta** o **Mandar a taller León**.
- Al escoger tracto o caja, las que tienen falla salen con ⚠; las no aptas no salen.

Las bitácoras (fila, viajes, asignaciones, taller y fallas) **no se pueden editar ni borrar**.

## Usuario sysadmin (ajustes)
Sólo para quien acompaña el arranque. Arriba escoge **trabajar como León / Tijuana** y tiene el menú **Ajustes**:
- **Fila de operadores:** cambiar lugar, hora de "libre desde" (una hora más temprana lo sube en la fila) y disponible / no disponible.
- **Tractos / Cajas:** lugar, taller sin motivo y "en USA".
- **Viaje en camino:** capturar un viaje que ya va en camino escogiendo operador, tracto y caja (cliente ARRANQUE si no se sabe).
- En el detalle de un viaje, **Ajuste sysadmin**: cambiar operador, tracto o caja sin trámites.
No pide motivo; en la bitácora queda "sysadmin". Más detalle en `ARRANQUE.md`.
