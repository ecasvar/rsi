-- 009: usuario sysadmin (ajustes sin trámites), cliente ARRANQUE y bitácora de ajustes de equipo.

-- Rol del usuario: logística (normal) o sysadmin (entra a los dos patios y tiene la pantalla Ajustes).
ALTER TABLE usuarios
    ADD COLUMN IF NOT EXISTS rol ENUM('logistica','sysadmin') NOT NULL DEFAULT 'logistica' AFTER patio_id;

-- Clientes ocultos: no salen en la lista al capturar ni en el catálogo de logística.
ALTER TABLE clientes
    ADD COLUMN IF NOT EXISTS oculto TINYINT(1) NOT NULL DEFAULT 0 AFTER activo;

-- Cliente para los viajes que ya iban en camino el día del arranque (los captura el sysadmin).
INSERT IGNORE INTO clientes (nombre, activo, oculto) VALUES ('ARRANQUE', 1, 1);

-- La fila anota los ajustes del sysadmin (lugar, hora de "libre desde", disponible / no disponible).
ALTER TABLE bitacora_fila MODIFY evento ENUM('alta','formado','no_disponible','cambio_fecha','regreso_confirmado',
                     'salio_a_viaje','regreso_a_su_lugar','acomodo_inicial','baja','reactivado','ajuste') NOT NULL;

-- Ajustes de tractos y cajas hechos por el sysadmin (lugar, en USA, taller). No se edita ni se borra.
CREATE TABLE IF NOT EXISTS bitacora_equipo (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    tipo        ENUM('tracto','caja') NOT NULL,
    equipo_id   INT UNSIGNED NOT NULL,
    detalle     VARCHAR(500) NOT NULL DEFAULT '',
    usuario_id  INT UNSIGNED NULL,
    fecha       DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_bitequipo (tipo, equipo_id, fecha),
    CONSTRAINT fk_bitequipo_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS bitacora_equipo_no_editar BEFORE UPDATE ON bitacora_equipo
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de equipo no se puede editar';

CREATE TRIGGER IF NOT EXISTS bitacora_equipo_no_borrar BEFORE DELETE ON bitacora_equipo
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de equipo no se puede borrar';
