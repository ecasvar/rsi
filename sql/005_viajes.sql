-- 005: viajes, bitácora de viajes y bitácora de asignaciones.

CREATE TABLE IF NOT EXISTS viajes (
    id               INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    patio_id         TINYINT UNSIGNED NOT NULL,          -- patio que captura y maneja el viaje
    lugar_salida_id  SMALLINT UNSIGNED NOT NULL,         -- de dónde salen operador, tracto y caja
    fecha_carga      DATETIME NOT NULL,
    cliente_id       INT UNSIGNED NOT NULL,
    lugar_carga      VARCHAR(150) NOT NULL,
    destino          VARCHAR(150) NOT NULL,
    sigue_usa        TINYINT(1) NOT NULL DEFAULT 0,      -- la caja sigue a USA (se deja en Tijuana)
    lugar_reporte_id SMALLINT UNSIGNED NOT NULL,         -- patio/lugar donde se reporta al terminar
    orden            VARCHAR(80)  NULL,
    seco             TINYINT(1) NOT NULL DEFAULT 0,
    temperatura      SMALLINT NULL,                      -- °F (NULL si es seco)
    llegada_estimada DATETIME NULL,
    maniobras        VARCHAR(100) NULL,                  -- informativo
    operador_id      INT UNSIGNED NULL,
    tracto_id        INT UNSIGNED NULL,
    caja_id          INT UNSIGNED NOT NULL,
    operador_formado_anterior DATETIME(6) NULL,          -- para regresarlo a su lugar si se cancela
    estado           ENUM('activo','liberado','cancelado') NOT NULL DEFAULT 'activo',
    creado_por       INT UNSIGNED NOT NULL,
    creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    liberado_en      DATETIME NULL,
    cancelado_en     DATETIME NULL,
    -- Garantía en la base: un operador, tracto o caja no puede estar en dos viajes activos a la vez.
    operador_activo  INT UNSIGNED AS (IF(estado = 'activo', operador_id, NULL)) PERSISTENT,
    tracto_activo    INT UNSIGNED AS (IF(estado = 'activo', tracto_id, NULL)) PERSISTENT,
    caja_activa      INT UNSIGNED AS (IF(estado = 'activo', caja_id, NULL)) PERSISTENT,
    UNIQUE KEY ux_viajes_operador_activo (operador_activo),
    UNIQUE KEY ux_viajes_tracto_activo (tracto_activo),
    UNIQUE KEY ux_viajes_caja_activa (caja_activa),
    KEY ix_viajes_estado_fecha (estado, fecha_carga),
    KEY ix_viajes_reporte (lugar_reporte_id, estado),
    CONSTRAINT fk_viajes_patio FOREIGN KEY (patio_id) REFERENCES patios (id),
    CONSTRAINT fk_viajes_salida FOREIGN KEY (lugar_salida_id) REFERENCES lugares (id),
    CONSTRAINT fk_viajes_reporte FOREIGN KEY (lugar_reporte_id) REFERENCES lugares (id),
    CONSTRAINT fk_viajes_cliente FOREIGN KEY (cliente_id) REFERENCES clientes (id),
    CONSTRAINT fk_viajes_operador FOREIGN KEY (operador_id) REFERENCES operadores (id),
    CONSTRAINT fk_viajes_tracto FOREIGN KEY (tracto_id) REFERENCES tractos (id),
    CONSTRAINT fk_viajes_caja FOREIGN KEY (caja_id) REFERENCES cajas (id),
    CONSTRAINT fk_viajes_usuario FOREIGN KEY (creado_por) REFERENCES usuarios (id),
    CONSTRAINT ck_viajes_temp CHECK (seco = 1 OR temperatura IS NOT NULL)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bitacora_viajes (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    viaje_id   INT UNSIGNED NOT NULL,
    evento     ENUM('alta','corregido','reprogramado','cancelado','operador_asignado','tracto_asignado',
                    'llegada_estimada','cambio_medio_viaje','liberado') NOT NULL,
    detalle    VARCHAR(1000) NOT NULL DEFAULT '',
    usuario_id INT UNSIGNED NULL,
    fecha      DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_bitviajes_viaje (viaje_id, fecha),
    CONSTRAINT fk_bitviajes_viaje FOREIGN KEY (viaje_id) REFERENCES viajes (id),
    CONSTRAINT fk_bitviajes_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS bitacora_viajes_no_editar BEFORE UPDATE ON bitacora_viajes
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de viajes no se puede editar';

CREATE TRIGGER IF NOT EXISTS bitacora_viajes_no_borrar BEFORE DELETE ON bitacora_viajes
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de viajes no se puede borrar';

-- A quién le tocaba, a quién se le dio y a quién se saltó (y por qué).
CREATE TABLE IF NOT EXISTS bitacora_asignaciones (
    id              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    viaje_id        INT UNSIGNED NOT NULL,
    lugar_salida_id SMALLINT UNSIGNED NOT NULL,
    le_tocaba_id    INT UNSIGNED NULL,     -- primero disponible de toda la fila del patio
    asignado_id     INT UNSIGNED NOT NULL, -- primero disponible del lugar de salida
    saltados        VARCHAR(1000) NOT NULL DEFAULT '',
    usuario_id      INT UNSIGNED NULL,
    fecha           DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY ix_bitasig_viaje (viaje_id),
    CONSTRAINT fk_bitasig_viaje FOREIGN KEY (viaje_id) REFERENCES viajes (id),
    CONSTRAINT fk_bitasig_salida FOREIGN KEY (lugar_salida_id) REFERENCES lugares (id),
    CONSTRAINT fk_bitasig_tocaba FOREIGN KEY (le_tocaba_id) REFERENCES operadores (id),
    CONSTRAINT fk_bitasig_asignado FOREIGN KEY (asignado_id) REFERENCES operadores (id),
    CONSTRAINT fk_bitasig_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TRIGGER IF NOT EXISTS bitacora_asignaciones_no_editar BEFORE UPDATE ON bitacora_asignaciones
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de asignaciones no se puede editar';

CREATE TRIGGER IF NOT EXISTS bitacora_asignaciones_no_borrar BEFORE DELETE ON bitacora_asignaciones
    FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La bitacora de asignaciones no se puede borrar';
