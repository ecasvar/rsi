-- 008: reportes de falla de tractos y cajas, por nivel.
--   baja:  se sigue usando; la revisa León (taller grande) cuando pase por ahí.
--   media: se sigue usando; la revisa el patio donde termina el viaje (o donde está la unidad).
--   alta:  queda NO APTA de inmediato (no se puede escoger para otro viaje); si va en viaje, lo termina.
-- Un reporte se cierra como 'arreglada' (con nota) o 'taller' (entró al taller de León). No se borra.

CREATE TABLE IF NOT EXISTS fallas (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo             ENUM('tracto','caja') NOT NULL,
    equipo_id        INT UNSIGNED NOT NULL,
    viaje_id         INT UNSIGNED NULL,          -- si se reportó desde un viaje
    nivel            ENUM('baja','media','alta') NOT NULL,
    descripcion      VARCHAR(300) NOT NULL,
    patio_revisa_id  TINYINT UNSIGNED NOT NULL,  -- patio al que le toca revisarla
    estado           ENUM('abierta','no_apta','arreglada','taller') NOT NULL DEFAULT 'abierta',
    reportada_en     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reportada_por    INT UNSIGNED NOT NULL,
    cerrada_en       DATETIME NULL,
    cerrada_por      INT UNSIGNED NULL,
    nota_cierre      VARCHAR(300) NULL,
    KEY ix_fallas_equipo (tipo, equipo_id, estado),
    KEY ix_fallas_patio (patio_revisa_id, estado),
    CONSTRAINT fk_fallas_viaje FOREIGN KEY (viaje_id) REFERENCES viajes (id),
    CONSTRAINT fk_fallas_patio FOREIGN KEY (patio_revisa_id) REFERENCES patios (id),
    CONSTRAINT fk_fallas_urep FOREIGN KEY (reportada_por) REFERENCES usuarios (id),
    CONSTRAINT fk_fallas_ucie FOREIGN KEY (cerrada_por) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS fallas_no_borrar BEFORE DELETE ON fallas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El reporte de falla no se puede borrar';

-- Cada paso de una falla (reportada, no apta, arreglada, a taller). No se edita ni se borra.
CREATE TABLE IF NOT EXISTS bitacora_fallas (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    falla_id    INT UNSIGNED NOT NULL,
    evento      ENUM('reportada','no_apta','arreglada','taller') NOT NULL,
    detalle     VARCHAR(500) NOT NULL DEFAULT '',
    usuario_id  INT UNSIGNED NULL,
    fecha       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_bitfallas_falla (falla_id, fecha),
    CONSTRAINT fk_bitfallas_falla FOREIGN KEY (falla_id) REFERENCES fallas (id),
    CONSTRAINT fk_bitfallas_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS bitacora_fallas_no_editar BEFORE UPDATE ON bitacora_fallas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de fallas no se puede editar';

CREATE TRIGGER IF NOT EXISTS bitacora_fallas_no_borrar BEFORE DELETE ON bitacora_fallas
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de fallas no se puede borrar';

-- La bitácora del viaje también anota las fallas que se reportan desde él.
ALTER TABLE bitacora_viajes MODIFY evento ENUM('alta','corregido','reprogramado','cancelado','operador_asignado','tracto_asignado',
                    'llegada_estimada','cambio_medio_viaje','liberado','falla') NOT NULL;
