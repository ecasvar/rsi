# SRI — Control de viajes refrigerados

Especificación desde cero (diciembre 2026). Reemplaza el enfoque de PHPRunner del proyecto `D:\flotilla`.

## 1. Cómo opera el cliente

- **Patios que operan: León y Tijuana.** Son los únicos que mandan.
- **México** no es patio: es un **punto de descanso** con un responsable. Ahí hay operadores, tractos y cajas que se usan por orden de León.
- **Culiacán** y **Los Mochis** también son puntos, pero los maneja **Tijuana**.
- **Equipo: cajas de 53 pies (por default) y de 48 pies como 2da opción** (ya casi obsoletas, pero se dejan). La mayoría de viajes son refrigerados (incluso bajo cero, ej. -13 °F), pero **también hay viajes SECO** (thermo apagado). Temperaturas en **°F**. (Aprobado con los Excel, diciembre 2026.)
- Se trabaja con **tracto + caja + operador**. **Viajes sencillos: una sola caja por viaje** (nunca full/doble).
- Los clientes son fijos; los viajes se conocen con anticipación.

## 1.1 Catálogos y datos iniciales

- **Se empieza limpio.** No se importa del Excel: ahí los nombres vienen revueltos con notas ("Pedro López descanso", "incapacidad" a un lado).
- Para pruebas se crea un **catálogo de nombres ficticios** de operadores.
- **Tractos:** por **número económico**.
- **Cajas:** por número, con su **tamaño (53 pies por default; 48 como 2da opción)** y, si la tiene, su **placa** (ej. "Caja 400 (86TY7E)"). En el Excel aparece junto con la temperatura (ej. **"405 35F"** = caja 405 a 35 °F). En el sistema van **separados**: caja y temperatura.
- **Temperatura:** en **°F**, o **SECO** si el viaje va sin thermo. Es la temperatura que la carga **debe traer** según la orden del cliente. **No se captura ninguna verificación**: logística la pone en el viaje y se la manda al operador en su mensaje; se confía en que el operador la revise.

## 2. Quién usa el sistema

- **Sólo logística/tráfico** (2 personas: una en León y otra en Tijuana).
  - **León y México son una sola operación**; la lleva **Orlando** (logística León).
  - **Tijuana captura sus propios viajes** (los que salen de Tijuana hacia el sur). Hoy lo opera **Araceli**.
  - **Usuarios (aprobado, diciembre 2026):** cada **patio** (León, Tijuana) tiene a su(s) usuario(s) **personales** (Orlando, Araceli). Si alguien se va, su usuario se **desactiva** (no se borra) y se crea uno para la persona nueva en el mismo patio. Así la bitácora siempre dice **quién** hizo cada cosa, y los permisos van por patio.
- **Los operadores NO usan el sistema.** Llevan más de 20 años y no quieren celular ni evidencias. **No hay módulo de operador.**
- Logística captura todo. **León captura todos los viajes de León y de México** (en el Excel la columna "OF." dice L o MX; México no captura).
- **Tráfico** son otras personas: apoyo interno que acompaña al operador por **WhatsApp y GPS** durante el viaje. **Tráfico NO entra al sistema.** Le reporta a logística por fuera.

## 3. Flujo de un viaje (etapa 1, León)

1. Hay una carga: **fecha de carga, cliente, lugar de carga** (Morelia, Jalisco, Guanajuato…), **temperatura**, **número de orden**, **destino** y **patio donde se reporta**.
   - **Un cliente puede tener varios lugares de carga** (ej. el mismo cliente carga en Celaya y en Michoacán).
   - **El lugar de carga se escribe a mano (texto libre) en cada viaje**; no es catálogo. Así lo pide logística (aprobado, diciembre 2026).
   - **Destino = dónde se entrega**, con nombre y ciudad (ej. **Walmart Culiacán**), no sólo la ciudad. **Se escribe a mano (texto libre)**, no es catálogo (aprobado, diciembre 2026).
   - **Patio donde se reporta** al terminar (ej. **Tijuana**). Es donde quedan disponibles tracto/caja y define en qué fila se forma el operador al liberar.
     Ejemplo: carga en Celaya → entrega en Walmart Culiacán → se reporta en patio Tijuana.
2. Logística asigna **operador, tracto y caja** (de León o del punto México).
   - **Se puede capturar un viaje SIN operador** y asignarlo después (aprobado, diciembre 2026). Pasa cuando los operadores están ocupados, por ejemplo esperando 1 o 2 días a que les reciban en Celaya, y se asigna cuando alguno se libera y ya descansó. En el tablero se ve como **"sin operador"**. Al asignarlo sale el siguiente de la fila en ese momento.
   - **Maniobras:** campo **informativo de texto libre** (ej. "NO MANIOBRAS", "2400", "$300 coordinación"). Normalmente sólo se cobran en viajes nacionales, no a USA. **Es opcional**: se puede dejar vacío. El sistema **no calcula ni valida nada** con él.
3. El viaje sale hacia el destino:
   - **Destino nacional** (ejemplo: Culiacán): se entrega y el equipo queda libre.
   - **Destino Estados Unidos:** el operador **deja la caja en Tijuana**. La caja sigue a USA; en Tijuana quedan **disponibles el tracto y el operador**.
4. **Cambios durante el viaje:** se puede cambiar el **operador** o el **tracto** a medio viaje (por ejemplo, si el tracto se descompone). Cada cambio queda en la bitácora: qué se cambió, por cuál, dónde, cuándo y por qué.
   - **Operador de reemplazo:** **logística escoge libremente** al que más convenga (no se usa la fila). El reemplazo **sale de la fila** y al liberar el viaje **se forma al final**, como en un viaje normal.
   - **Operador que sale** (ej. enfermo): queda **no disponible** hasta que logística lo cambie.
   - **Si sólo se cambia el tracto**, el operador sigue con el viaje.
   - **Tracto descompuesto:** entra a **taller** y no está disponible.
   - **Caja:** se puede cambiar si va **vacía**, o si va **cargada con trasbordo** (la carga se pasa a la otra caja, p. ej. por falla mecánica). Logística indica cuál de los dos casos es y queda en la bitácora.
5. Taller: sólo si la unidad viajó mal. **Logística decide y solicita el servicio o taller** de tractos y cajas. **El taller grande está en León** (reparaciones mayores y golpes). Los arreglos chicos (llanta, foco, espejo) se pueden hacer en el patio donde termina el viaje (ver 3.0.4 Reportes de falla). Si hay un detalle en carretera, se manda una **unidad de apoyo** a revisarlo.
6. **Tractos y cajas se escogen libremente** (sin turno), entre los disponibles y que no estén en taller.
7. **Llegada estimada al cliente:** la captura logística, ya con sus **2 horas de tolerancia** incluidas (el sistema no suma nada).
   - **No hay tiempo fijo para que se desocupen** operador, tracto y caja: al cliente le pueden decir "espera 1 hora" o "espera 2 días", y pasa muy seguido.
   - Por eso **sólo la liberación** los vuelve disponibles. La llegada estimada es informativa.
   - **Aprobado (sin captura extra):** el tablero resalta los viajes que ya pasaron su llegada estimada y siguen sin liberar, como recordatorio para revisar el GPS. Si llega bien, no pasa por taller.

### 3.0.2 Reglas de captura (aprobado, diciembre 2026)

- **Sin operador:** el viaje se puede guardar sin operador y **también sin tracto**; la **caja siempre** se captura. Se asignan después.
- **Corregir datos** (orden, destino, temperatura, maniobras, etc.): se permite **mientras el viaje está "por cargar"**; queda en bitácora qué se cambió.
- **Llegada estimada: opcional**; se puede poner o cambiar después mientras el viaje no esté liberado.
- **Reprogramar y cancelar: sólo mientras está "por cargar".** Ya cargado, aplica el cambio a medio viaje.

### 3.0.3 Liberar y cambios a medio viaje (aprobado, diciembre 2026)

- **Liberar** un viaje que termina en el otro patio: lo puede liberar **cualquiera de los dos patios** (el que lo capturó o el que lo recibe); la bitácora dice quién.
- **Caja que sigue a USA:** al liberar queda en **Tijuana marcada "En USA"**. Tijuana la escoge cuando regresa cargada para su viaje al sur, o con "regresó vacía" vuelve a estar disponible en Tijuana.
- **Taller** se hace junto con esta fase (antes fase 6): meter y sacar tractos y cajas del taller (sólo León), con motivo.
- **Reemplazo de operador:** puede ser de **cualquier lugar**, incluso del otro patio.
- **Operador que sale:** logística escoge en qué lugar queda (default: lugar de salida del viaje); queda formado al final y **no disponible** hasta "Ya se reportó".
- **Trasbordo de caja cargada:** **sí se permite** (confirmado por el usuario); queda marcado como TRASBORDO en la bitácora con dónde, cuándo y por qué.

### 3.0.4 Reportes de falla (aprobado, diciembre 2026)

- **Reportar falla** (botón en el detalle del viaje, debajo de Acciones; o en Taller / USA para una unidad parada): logística escoge **tracto o caja**, escribe **qué tiene** y el **nivel**. **Sólo avisa:** el viaje sigue igual, con el mismo tracto y caja. Si hay que cambiar la unidad en el camino, se usa el cambio a medio viaje.
- **Baja** (ej. seguro de la puerta): se sigue usando; la revisa **León** cuando pase por ahí.
- **Media** (ej. luz trasera, espejo): se sigue usando; la revisa el **patio donde termina el viaje** (o donde está la unidad, si no va en viaje).
- **Alta** (ej. llanta tronada, sin luz delantera, golpe): queda **NO APTA de inmediato**; termina su viaje y ya no se puede escoger. Al liberar: si el viaje termina en **León**, entra **directo al taller**; si termina en otro lugar, queda **no apta ahí** para que la revisen.
- **Revisión:** el patio ve en su tablero las fallas que le tocan. Cualquiera de los dos patios puede marcar **Arreglada** (nota obligatoria de qué se hizo), **No apta** o **Mandar a taller León**. Al entrar a taller se cierran todas las fallas abiertas de esa unidad.
- Las unidades **no aptas no aparecen** para escoger; las que tienen falla baja o media aparecen con aviso.
- Todo queda en la **bitácora de fallas** (no se edita ni se borra) y en la bitácora del viaje.

### 3.0.5 Usuario sysadmin y arranque (aprobado, diciembre 2026)

- **sysadmin:** usuario de ajustes para quien acompaña el arranque. Entra por la misma dirección; escoge arriba "trabajar como León / Tijuana" y puede hacer todo lo de logística más el menú **Ajustes**: mover operadores de lugar y de posición en la fila (hora de "libre desde"), disponible / no disponible, lugar de tractos y cajas, taller sin motivo, "en USA", capturar viajes que ya van en camino escogiendo operador, tracto y caja, y cambiar operador / tracto / caja de un viaje sin trámites.
- **Sin motivo:** en las bitácoras queda "sysadmin". Las bitácoras siguen sin poder borrarse; para deshacer se vuelve a cambiar.
- **Cliente ARRANQUE:** para los viajes en camino del día del arranque. Logística no lo ve en sus listas.
- **Plan de arranque:** ver `docs/ARRANQUE.md` (práctica, carga del Excel la noche antes, días con Excel y sistema a la vez).

### 3.0.1 Viajes que salen de Tijuana (etapa 1)

- **Tijuana importa de USA:** a Tijuana **sólo llega la caja cargada** desde USA.
- Tijuana le asigna **tracto y operador** a esa caja y la manda a México, León o cualquier estado del sur.
- **Los captura Tijuana**, y Tijuana pone en cada viaje el **patio donde se reporta** al terminar (**León o México**). Ahí lo recibe León/México: queda en su "por llegar" y, al liberarlo, el operador se forma en la fila de León.
- En la captura de Tijuana, "se reporta en" sólo ofrece **León o México**, y no aparece "la caja sigue a USA" (sólo aplica a viajes que se reportan en Tijuana).
- **Regreso en vacío** (Tijuana → León/México): botón aparte en Viajes. Sin cliente ni carga; operador = siguiente de la fila; tracto obligatorio y caja opcional. No se corrige: se reprograma o se cancela. El mensaje de WhatsApp dice "REGRESO EN VACÍO".
- Puede capturarse **sin operador** (la caja ya está cargando y el operador se asigna después), igual que en León.

### 3.0 Viajes firmes, reprogramar y cancelar

- **Un viaje capturado es firme:** si logística pone "2 de diciembre, 12 pm", ese día a esa hora deben estar ahí operador, tracto y caja. No es un "tal vez".
- **Quedan apartados desde que se captura el viaje** (aprobado, diciembre 2026):
  - El **operador sale de la fila** en ese momento; el siguiente viaje toma al que sigue.
  - El **tracto y la caja** dejan de aparecer como disponibles; **no se pueden usar en ningún otro viaje**, aunque estén parados en patio y el viaje sea días después.
  - En el tablero se ven como **"comprometidos"** para ese viaje (con su fecha), no como libres.
  - Sólo vuelven a estar disponibles al **liberar** o **cancelar** el viaje (o si logística los cambia en el viaje).
- **Volumen:** hasta **6 a 8 viajes por día**.
- **A veces el cliente cambia a última hora** ("no era el 2, era el 3"). Logística puede:
  - **Reprogramar** (cambiar fecha y hora), o
  - **Cancelar** el viaje.
  Ambos quedan en la bitácora con motivo.
- **Cancelar:** el operador asignado **regresa a su lugar** en la fila (no viajó). Tracto y caja quedan disponibles.
- **Reprogramar:** el operador **conserva el viaje** con la nueva fecha (igual tracto y caja).

### 3.1 Estados automáticos por fecha (sin confirmar nada)

- Hoy León lleva un **Excel**: "operador X, mañana 10 am en Celaya con tal cliente". Los clientes son fijos y el operador ya sabe dónde es. **Nadie confirma** si cargó o no.
- Ese Excel se **manda a Tijuana**, y Tijuana **copia lo mismo** en su lista de "por llegar".
- **En el sistema no habrá doble captura:** León captura el viaje una vez y el **estado se calcula solo con la fecha y la hora**:
  - Antes de la hora de carga → **por cargar**.
  - Desde la hora de carga → **cargando / en viaje** (la caja ya se considera cargada; sólo se cambia con trasbordo).
  - En Tijuana el mismo viaje aparece solo en **por llegar**, con su fecha estimada.
- **El fin del viaje NO es automático.** Al llegar con el cliente a veces no hay espacio y el operador **espera 1 o 2 días para descargar**; luego se reporta a patio.
  Logística ve en su **GPS** que el tracto ya va para patio y **cierra (libera) el viaje a mano**. Al liberarlo:
  - el operador se forma **al final de la fila** del patio que maneja donde llegó, salvo que haya pedido vacaciones, incapacidad, permiso, etc.;
  - el tracto y la caja quedan **disponibles** ahí.
- **Regla de oro: logística captura lo menos posible.** Nada de horas de llegada, salida, espera, etc. Sólo: alta del viaje, cambios a medio viaje (si los hay) y liberar.
- **GPS:** no se conecta en la etapa 1 (quizá en otra fase).
- Es un **círculo**: cada patio ve lo que tiene **por cargar, por salir y por llegar** del otro.
- Excel reales revisados (27, 28 y 30 nov 2026): ver `docs/ANALISIS_EXCEL.md`.

### 3.2 Mensaje para el operador (aprobado)

- Hoy logística **copia del Excel la fila de cada viaje pendiente del día, uno por uno, y se la pega a cada operador** por WhatsApp.
- El operador **casi nunca contesta** (si va, si llegó, si ya cargó); hay que rogarle. **Así lo quieren llevar**: el sistema no pide confirmaciones al operador.
- El mensaje **sí le llega al operador por WhatsApp**: con él sabe tracto, caja, temperatura y cuándo salir para llegar a tiempo a cargar.
- En cada viaje habrá un botón **"Enviar por WhatsApp"** que **abre el chat de WhatsApp de ese operador con el mensaje ya escrito**; logística sólo revisa y da "enviar". (Aprobado, diciembre 2026.)

  > **Pedro López** – Carga: mañana 2/dic a las 10:00 am
  > Lugar de carga: Celaya – Cliente: Fulano
  > Destino: Tijuana (caja para USA)
  > Tracto 12 · Caja 405 · **35 °F**
  > Orden: 12345

  (Los campos exactos se confirman con los Excel de León y Tijuana.)
- Para esto, el catálogo de operadores guarda el **celular** de cada uno.
- Además, un botón **"Copiar mensaje"** por si el operador no tiene celular registrado o WhatsApp no abre.
- En la lista de viajes del día, un botón por fila para ir enviando uno tras otro.
- El sistema **no envía nada solo** (no hay conexión automática con WhatsApp): siempre es logística quien da "enviar".

## 4. Rol de operadores (turnos)

- Hay **dos listas**, una por patio que manda:
  - **León** maneja **León y México**.
  - **Tijuana** maneja **Tijuana, Culiacán y Los Mochis**.
- **Cuando un operador llega a cualquier lugar, se forma al final** de la lista del patio que manda ese lugar.
  Ejemplo: llega a Culiacán → al final de la lista de Tijuana.
- Los operadores **no son fijos de un patio**: son de la lista del lugar donde estén.
- **Patio de salida (aprobado, diciembre 2026):** al capturar el viaje, logística escoge de dónde sale (**León o México**). El sistema pone al **primero de la fila que esté en ese lugar**, aunque no sea el primero de toda la fila (por temas de logística, si la carga está por México sale de México).
  Ejemplo: fila Luis (León), Raúl (México), Daniel (León) → sale de México: va Raúl; sale de León: va Luis.
  - En México **casi siempre hay** operadores, tractos y cajas (los que llegan cargados de Tijuana). Si en algún caso no hay nadie disponible en México, logística cambia el patio de salida a **León**.
  - Tractos y cajas que se ofrecen: los del patio de salida.
- **No se cuida el descanso:** si llegó y no ha descansado, igual entra a la fila. Al cliente no le importa.
- Cuando salen viajes, se toman **los siguientes de la lista**, en orden. Así nadie pelea por "me tocaba a mí" o "su viaje es mejor".
- Quien no está disponible **se salta** hasta su fecha de regreso. Motivos: **vacaciones, incapacidad, enfermedad** (y permiso).
  Ejemplo: Luis, de vacaciones hasta el 10 de diciembre.
- **Problema de hoy:** en el Excel dice "incapacidad, regresa 1/12/2026", y logística tiene que hablar a patio para saber si ya se reportó y si le toca. **Propuesta:** el día de regreso el sistema lo marca **"por confirmar regreso"** y logística sólo da un clic de "ya se reportó" (o cambia la fecha). **Resuelto: conserva su lugar en la fila.**
- **Al capturar un viaje, el operador sale fijo** (el siguiente de la fila) y **logística no lo puede cambiar**. Sólo puede **ver quién sigue** (los próximos 3 y dónde están) (aprobado, diciembre 2026). El único cambio de operador permitido es el **cambio a medio viaje** (sección 3, paso 4).
- **No se brinca a nadie ni se rechazan viajes.** Al que le toca se va, sea corto o largo, nuevo o de años. Sólo se salta a quien no está disponible.
- Toda asignación queda en una **bitácora que no se edita ni se borra**: a quién le tocaba, a quién se le dio y, si se saltó a alguien por no estar disponible, el motivo.

## 5. Tablero

Una pantalla para los 2 de tráfico:
- Viajes por cargar (fecha, lugar, temperatura, orden).
- Viajes en tránsito y fecha estimada de llegada.
- Lo que va a llegar a mi patio (Tijuana ve las cajas que vienen a dejar para USA).
- Tractos, cajas y operadores disponibles por lugar (León, México, Tijuana).
- Unidades en taller.
- Siguiente operador en turno.

## 6. Etapas

- **Etapa 1 (ahora):** León ↔ Tijuana funcionando: viajes, asignación de operador/tracto/caja, rol de turnos, entrega de cajas a Tijuana para USA, **viajes de regreso cargados de Tijuana al sur** (ej. zanahoria de Arvin a Irapuato) y **regresos en vacío** cuando sobran tractos y cajas en Tijuana, tablero, taller.
- **Después:**
  - Solicitudes repartidas a varios destinos (ej. 3 Jalisco, 1 Michoacán, 2 Celaya).
  - Lo que pida el cliente al probarlo.

## 7. Tecnología

- **PHP puro** (sin PHPRunner) + **MariaDB**, consultas preparadas con PDO.
- Se sube al mismo servidor que ya corre PHP.
- Base de pruebas local propia (propuesta: puerto **3309**), separada de flotilla (3308) y NuFleet (3307).

## 8. Dudas abiertas (preguntar al cliente)

1. ~~¿Al terminar va al final?~~ **Resuelto:** sí, al final de la lista del patio que manda donde llegó; sin regla de descanso.
2. ~~¿Conserva su lugar al regresar?~~ **Resuelto:** sí, conserva su lugar.
3. ~~¿Brincar a alguien?~~ **Resuelto:** no. Al que le toca, se va, sea viaje corto o largo, operador nuevo o de años. Sólo se salta a los no disponibles.
4. ~~¿Rechazar viajes?~~ **Resuelto:** no. Logística asigna y el operador no puede decir que no.
5. ~~¿Una sola fila?~~ **Resuelto:** una fila por patio que manda; se toma al primero de la fila que esté en el patio de salida.
6. ~~¿Turno de tractos y cajas?~~ **Resuelto:** se escogen libres entre los disponibles y fuera de taller.
7. ¿Qué columnas tiene el tablero que usan hoy? (Pedir foto o copia.)
8. ~~¿Migrar datos?~~ **Resuelto:** se empieza limpio, con catálogo de nombres ficticios para pruebas.
17. ~~¿Botón copiar mensaje?~~ **Resuelto:** sí (ver 3.2).
18. ~~¿Cancelar?~~ **Resuelto:** el operador regresa a su lugar.
19. ~~¿Reprogramar?~~ **Resuelto:** el operador conserva el viaje.
9. ~~¿Quién decide taller?~~ **Resuelto:** logística decide y solicita servicio/taller. Logística es el encargado de todo en su patio.
14. ~~¿Tráfico = logística?~~ **Resuelto:** son distintas. Tráfico acompaña por WhatsApp/GPS. Tráfico no entra al sistema.
15. ~~¿Recordatorio?~~ **Resuelto:** sí, se pone.
16. ~~¿Reemplazo y la fila?~~ **Resuelto:** sale de la fila y al liberar se forma al final.
- **No programar nada hasta ver los Excel de León y Tijuana.**
20. ~~¿Maniobras?~~ **Resuelto:** campo informativo de texto libre; no hace nada.
24. ~~¿"466-356"?~~ **Resuelto:** no son dos cajas. Fue un **trasbordo**: venía de USA en la 466, tuvo falla mecánica y la carga se pasó a la 356. **Todos los viajes son sencillos (una sola caja), nunca full.**
27. **Trasbordo de caja cargada:** la regla dice que una caja cargada NO se cambia, pero el caso 466→356 sí pasó. ¿Se permite cambiar caja cargada sólo por falla mecánica (con motivo en bitácora)? **Resuelto: sí se permite el trasbordo**, queda en bitácora.
25. ~~¿Quién captura los viajes de Tijuana?~~ **Resuelto:** Tijuana, y pone el patio donde se reporta (León o México).
26. ~~¿Patio de salida?~~ **Resuelto:** sí; si no hay nadie en México, se cambia a León.
21. ~~¿Cliente?~~ **Resuelto:** **catálogo de clientes** (se escoge de lista). Lugar de carga y destino siguen en texto libre.
23. ~~¿Operador más cercano?~~ **Resuelto:** con el patio de salida (ver sección 4).
22. ~~**Viajes en vacío Tijuana → León:**~~ **Resuelto (diciembre 2026):** los captura **Tijuana** cuando sobran tractos y cajas. Sin cliente ni carga, marcado **VACÍO**. El operador es el **siguiente de la fila** de Tijuana. **Tracto obligatorio, caja opcional.** Se reporta en **León o México**.
10. ~~¿Reemplazo a medio viaje?~~ **Resuelto:** lo escoge logística, el que más convenga.
11. ~~¿Llegada estimada?~~ **Resuelto:** la pone logística + 2 horas de tolerancia. Logística ya las incluye; el sistema no suma nada.
12. ~~¿Esperando descarga?~~ **Resuelto:** no; sólo se libera al final.
13. ~~¿GPS?~~ **Resuelto:** no en etapa 1; otra fase.
29. ~~¿Cómo se arranca?~~ **Resuelto (diciembre 2026):** carga del Excel la noche antes y usuario sysadmin para ajustes (ver 3.0.5 y `ARRANQUE.md`).
28. ~~¿Arreglos chicos en Tijuana?~~ **Resuelto (diciembre 2026):** sí, con reportes de falla por nivel (ver 3.0.4).
