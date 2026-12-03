# Análisis de los Excel de León y Tijuana (27, 28 y 30 nov 2026)

Archivos: "ROLL LEON DEL ..." (viernes, sábado, lunes) y "ROLL DE TIJUANA SRI ..." (viernes, sábado, lunes). No hay domingo.

## Excel de León (hoja "ROLL OFICINA LEON")

Secciones, en orden:

1. **UNIDADES EN TRÁNSITO**: viajes que ya cargaron y van en camino.
2. **UNIDADES CARGANDO**: viajes de hoy y mañana (operador ya asignado). Al operador ya avisado le ponen "$ya$".
3. **SOLICITUD DE VIAJES**: cargas pedidas que todavía no tienen tracto, caja ni operador.
4. **STATUS DE UNIDADES DISPONIBLES**: lista **numerada** de operadores con su tracto. Va ordenada por **fecha y hora de llegada**, así que **es la fila**. Dice de dónde vienen (Tijuana, Culiacán, Los Mochis, Hermosillo) y si están "VACIO EN LEON" o "VACIO EN MEXICO". Las notas van pegadas al nombre: "(INCAPACIDAD 30/11/2026)", "06-10/12/2026", "PERMISO SABADO".
5. **UNIDADES POR ARRIBAR**: lo que viene de Tijuana o del norte hacia León o México.
6. **REMOLQUES**: cajas en patio León, en patio México, cargadas y rechazadas, con notas como "FALTA GPS", "REVISION ABS" o "FALTA SOLDAR".

Columnas de los viajes:
- INSTRUCCIONES CCP: quién elabora la carta porte (Joel, Merced, Luisa, Edgar, Osvaldo).
- OF.: **L** (León) o **MX** (México).
- FECHA Y HORA CARGA.
- THERMO/TEMPERATURA: caja + temperatura, ej. "460 (32°F)", "410 (-13°F)", "398 (SECO)".
- TRACTO, OPERADOR, CLIENTE ("(E)" = exportación, "(N)" = nacional), ORIGEN, DESTINO.
- ETA: a veces trae 1ra y 2da entrega.
- ORDEN DE EMBARQUE ("PENDIENTE", "DT: ...", "ID: ...", "TO-...").
- (TOTAL MANIOBRAS): ej. "NO MANIOBRAS", 2400, 4000, "$300 COORDINACION".
- Shipment ID.

Otras hojas: "CONCENTRADO (E)" (historial Driscoll's 2021-2022), "RUTAS SRI" y "CONECTIVIDAD". Parecen de consulta y no se usan a diario.

## Excel de Tijuana (una hoja)

- **UNIDADES EN TRÁNSITO**: lo que salió de Tijuana o del norte hacia el sur. Son **viajes cargados de regreso** desde USA o Sonora (Arvin, Yuma, Lynden WA, Los Angeles, Caborca, Los Mochis) a Irapuato, Hidalgo, Michoacán, Toluca o México.
- **CARROS CARGANDO**: cajas cargándose en USA. Muchas dicen **"SIN OPERADOR"**: la caja se carga primero y el operador se asigna después.
- **CARROS DESCARGANDO**: los que llegaron de León y están descargando en Tijuana, Culiacán o USA.
- **CARROS PENDIENTES DE ARRIBO**: lo que viene de León o México hacia Tijuana. Es lo mismo que León tiene en "en tránsito" y "cargando".
- Encabezado: "QUEDAN 248-262-376-230-264-234 cajas de 48 pies Tijuana".

## Lo que choca con la especificación

1. **No todo es refrigerado ni de 53 pies.** Hay viajes **SECO** (thermo apagado), cajas de **48 pies** y temperaturas bajo cero (-13 °F, -10 °F).
2. **México sí captura viajes** (OF. = MX, con su propia gente de carta porte).
3. **Tijuana sí asigna operadores y manda viajes cargados al sur.** Los regresos de USA se hacen hoy y no son vacíos. El "VACIO EN LEON" significa que ya descargó en León. En la especificación esto estaba marcado como "después".
4. **Hay más campos:** quién elabora la carta porte, producto, agrícola/proveedor, truck#, Shipment ID, 1ra y 2da entrega, y maniobras con monto.
5. **Cajas con placas** ("Caja 400 (86TY7E)"), cajas **rechazadas** y cajas con fallas aunque no estén en taller.
6. **Dos cajas en un viaje**: "466-356 (34°F)".
7. **Viajes sin operador**: se capturan primero con la caja y después se asigna el operador.
