-- 006: taller, cajas en USA y datos de liberación.

ALTER TABLE cajas
    ADD COLUMN IF NOT EXISTS en_usa TINYINT(1) NOT NULL DEFAULT 0 AFTER lugar_id;

ALTER TABLE viajes
    ADD COLUMN IF NOT EXISTS liberado_por INT UNSIGNED NULL AFTER liberado_en;

-- Taller (único, en León). Cada entrada es un registro; al salir se pone la fecha de salida. No se borra.
CREATE TABLE IF NOT EXISTS taller (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo             ENUM('tracto','caja') NOT NULL,
    equipo_id        INT UNSIGNED NOT NULL,
    motivo           VARCHAR(300) NOT NULL,
    viaje_id         INT UNSIGNED NULL,        -- si entró por un cambio a medio viaje
    entrada          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    usuario_entrada  INT UNSIGNED NOT NULL,
    salida           DATETIME NULL,
    usuario_salida   INT UNSIGNED NULL,
    nota_salida      VARCHAR(300) NULL,
    -- Un mismo equipo no puede estar dos veces en taller al mismo tiempo.
    equipo_abierto   VARCHAR(20) AS (IF(salida IS NULL, CONCAT(tipo, ':', equipo_id), NULL)) PERSISTENT,
    UNIQUE KEY ux_taller_abierto (equipo_abierto),
    KEY ix_taller_equipo (tipo, equipo_id),
    CONSTRAINT fk_taller_viaje FOREIGN KEY (viaje_id) REFERENCES viajes (id),
    CONSTRAINT fk_taller_uent FOREIGN KEY (usuario_entrada) REFERENCES usuarios (id),
    CONSTRAINT fk_taller_usal FOREIGN KEY (usuario_salida) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS taller_no_borrar BEFORE DELETE ON taller
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El registro de taller no se puede borrar';
