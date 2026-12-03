-- Datos FICTICIOS sólo para pruebas. No correr en el servidor real.
-- Idempotente: INSERT IGNORE sobre números únicos / nombres.

INSERT IGNORE INTO clientes (nombre) VALUES
    ('FRUTAS DEL BAJIO'), ('BERRIES DEL VALLE'), ('LACTEOS OCCIDENTE'),
    ('BOTANAS DEL NORTE'), ('JUGOS LA PRADERA'), ('CONGELADOS PACIFICO');

INSERT IGNORE INTO tractos (numero, lugar_id) VALUES
    ('101', 1), ('102', 1), ('103', 1), ('104', 1), ('105', 1),
    ('201', 2), ('202', 2), ('203', 2),
    ('301', 3), ('302', 3), ('303', 3),
    ('401', 4);

INSERT IGNORE INTO cajas (numero, tamano, placa, lugar_id) VALUES
    ('501', '53', 'PRB001A', 1), ('502', '53', 'PRB002A', 1), ('503', '53', NULL, 1),
    ('504', '53', NULL, 1), ('505', '48', NULL, 1),
    ('601', '53', 'PRB101B', 2), ('602', '53', NULL, 2), ('603', '53', NULL, 2),
    ('701', '53', NULL, 3), ('702', '53', NULL, 3), ('703', '53', NULL, 3), ('704', '48', NULL, 3),
    ('801', '53', NULL, 4), ('802', '53', NULL, 4),
    ('901', '53', NULL, 5);

-- Operadores: sólo se insertan si la tabla está vacía (los nombres pueden repetirse en la vida real).
INSERT INTO operadores (nombre, celular, lugar_id)
SELECT * FROM (
    SELECT 'PEDRO LOPEZ RAMOS' AS nombre, '4770000001' AS celular, 1 AS lugar_id UNION ALL
    SELECT 'LUIS GOMEZ ORTA',        '4770000002', 1 UNION ALL
    SELECT 'DANIEL RIOS PALMA',      '4770000003', 1 UNION ALL
    SELECT 'HUGO TORRES VEGA',       '4770000004', 1 UNION ALL
    SELECT 'JORGE SALAS NIETO',      NULL,         1 UNION ALL
    SELECT 'RAUL MENDOZA CRUZ',      '5500000001', 2 UNION ALL
    SELECT 'FELIPE CRUZ ANAYA',      '5500000002', 2 UNION ALL
    SELECT 'MARIO BELTRAN SOTO',     '5500000003', 2 UNION ALL
    SELECT 'MARTIN RUIZ LARA',       '6640000001', 3 UNION ALL
    SELECT 'OSCAR PENA MORA',        '6640000002', 3 UNION ALL
    SELECT 'CARLOS VEGA LUNA',       '6640000003', 3 UNION ALL
    SELECT 'ARTURO NAVA REYES',      '6640000004', 3 UNION ALL
    SELECT 'LUIS HERRERA DIAZ',      '6670000001', 4 UNION ALL
    SELECT 'RAMON IBARRA PAZ',       '6670000002', 4 UNION ALL
    SELECT 'JAVIER OCHOA LEAL',      '6680000001', 5
) AS d
WHERE NOT EXISTS (SELECT 1 FROM operadores);
