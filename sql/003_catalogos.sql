-- 003: catálogos de clientes, operadores, tractos y cajas.
-- Nada se borra: se marca como inactivo para no perder el historial.

CREATE TABLE IF NOT EXISTS clientes (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(120) NOT NULL UNIQUE,
    activo         TINYINT(1) NOT NULL DEFAULT 1,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS operadores (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nombre         VARCHAR(120) NOT NULL,
    celular        VARCHAR(10)  NULL,
    lugar_id       SMALLINT UNSIGNED NOT NULL,
    activo         TINYINT(1) NOT NULL DEFAULT 1,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_operadores_lugar (lugar_id),
    CONSTRAINT fk_operadores_lugar FOREIGN KEY (lugar_id) REFERENCES lugares (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tractos (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    numero         VARCHAR(20) NOT NULL UNIQUE,
    lugar_id       SMALLINT UNSIGNED NOT NULL,
    activo         TINYINT(1) NOT NULL DEFAULT 1,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_tractos_lugar (lugar_id),
    CONSTRAINT fk_tractos_lugar FOREIGN KEY (lugar_id) REFERENCES lugares (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cajas (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    numero         VARCHAR(20) NOT NULL UNIQUE,
    tamano         ENUM('53','48') NOT NULL DEFAULT '53',
    placa          VARCHAR(15) NULL,
    lugar_id       SMALLINT UNSIGNED NOT NULL,
    activo         TINYINT(1) NOT NULL DEFAULT 1,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY ix_cajas_lugar (lugar_id),
    CONSTRAINT fk_cajas_lugar FOREIGN KEY (lugar_id) REFERENCES lugares (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
