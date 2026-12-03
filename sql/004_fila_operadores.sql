-- 004: fila (rol de turnos) de operadores y su bitácora.
-- El orden de la fila es formado_en (fecha y hora en que se formó). Quien está "no disponible" conserva su lugar.

ALTER TABLE operadores
    ADD COLUMN IF NOT EXISTS estado ENUM('disponible','no_disponible','en_viaje') NOT NULL DEFAULT 'disponible' AFTER lugar_id,
    ADD COLUMN IF NOT EXISTS formado_en DATETIME(6) NULL DEFAULT CURRENT_TIMESTAMP(6) AFTER estado,
    ADD COLUMN IF NOT EXISTS motivo_no_disp ENUM('vacaciones','incapacidad','enfermedad','permiso') NULL AFTER formado_en,
    ADD COLUMN IF NOT EXISTS regreso_fecha DATE NULL AFTER motivo_no_disp,
    ADD COLUMN IF NOT EXISTS nota_no_disp VARCHAR(200) NULL AFTER regreso_fecha;

CREATE INDEX IF NOT EXISTS ix_operadores_fila ON operadores (estado, formado_en);

-- Bitácora de la fila: NO se edita ni se borra (lo impiden los disparadores de abajo).
CREATE TABLE IF NOT EXISTS bitacora_fila (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    operador_id INT UNSIGNED NOT NULL,
    evento      ENUM('alta','formado','no_disponible','cambio_fecha','regreso_confirmado',
                     'salio_a_viaje','regreso_a_su_lugar','acomodo_inicial','baja','reactivado') NOT NULL,
    detalle     VARCHAR(255) NOT NULL DEFAULT '',
    lugar_id    SMALLINT UNSIGNED NULL,
    usuario_id  INT UNSIGNED NULL,
    fecha       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_bitacora_fila_operador (operador_id, fecha),
    CONSTRAINT fk_bitfila_operador FOREIGN KEY (operador_id) REFERENCES operadores (id),
    CONSTRAINT fk_bitfila_lugar FOREIGN KEY (lugar_id) REFERENCES lugares (id),
    CONSTRAINT fk_bitfila_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS bitacora_fila_no_editar BEFORE UPDATE ON bitacora_fila
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de la fila no se puede editar';

CREATE TRIGGER IF NOT EXISTS bitacora_fila_no_borrar BEFORE DELETE ON bitacora_fila
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de la fila no se puede borrar';

-- Operadores que ya existían (sin bitácora todavía): se forman en el orden en que se dieron de alta.
UPDATE operadores o
   SET o.formado_en = DATE_ADD(o.creado_en, INTERVAL o.id MICROSECOND)
 WHERE o.estado <> 'en_viaje'
   AND NOT EXISTS (SELECT 1 FROM bitacora_fila b WHERE b.operador_id = o.id);

-- Primer registro en bitácora para los operadores que ya existían.
INSERT INTO bitacora_fila (operador_id, evento, detalle, lugar_id, fecha)
SELECT o.id, 'alta', 'Alta (registro inicial de la fila)', o.lugar_id, o.formado_en
  FROM operadores o
 WHERE NOT EXISTS (SELECT 1 FROM bitacora_fila b WHERE b.operador_id = o.id);

-- Parámetros generales (ej. si el acomodo inicial de la fila ya se cerró, por patio).
CREATE TABLE IF NOT EXISTS parametros (
    clave VARCHAR(60) NOT NULL PRIMARY KEY,
    valor VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
