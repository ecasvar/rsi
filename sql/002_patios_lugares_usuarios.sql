-- 002: patios que mandan, lugares, usuarios e intentos de inicio de sesión.

CREATE TABLE IF NOT EXISTS patios (
    id     TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    clave  VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(60) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO patios (id, clave, nombre) VALUES
    (1, 'LEON',    'León'),
    (2, 'TIJUANA', 'Tijuana');

CREATE TABLE IF NOT EXISTS lugares (
    id           SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
    nombre       VARCHAR(60) NOT NULL UNIQUE,
    patio_id     TINYINT UNSIGNED NOT NULL,
    tiene_taller TINYINT(1) NOT NULL DEFAULT 0,
    orden        SMALLINT NOT NULL DEFAULT 0,
    CONSTRAINT fk_lugares_patio FOREIGN KEY (patio_id) REFERENCES patios (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO lugares (id, nombre, patio_id, tiene_taller, orden) VALUES
    (1, 'León',       1, 1, 1),
    (2, 'México',     1, 0, 2),
    (3, 'Tijuana',    2, 0, 3),
    (4, 'Culiacán',   2, 0, 4),
    (5, 'Los Mochis', 2, 0, 5);

CREATE TABLE IF NOT EXISTS usuarios (
    id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario        VARCHAR(40)  NOT NULL UNIQUE,
    nombre         VARCHAR(120) NOT NULL,
    contrasena     VARCHAR(255) NOT NULL,
    patio_id       TINYINT UNSIGNED NOT NULL,
    activo         TINYINT(1) NOT NULL DEFAULT 1,
    creado_en      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ultimo_acceso  DATETIME NULL,
    CONSTRAINT fk_usuarios_patio FOREIGN KEY (patio_id) REFERENCES patios (id),
    CONSTRAINT ck_usuarios_contrasena CHECK (contrasena <> '')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS intentos_login (
    id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    usuario VARCHAR(40) NOT NULL,
    ip      VARCHAR(45) NOT NULL,
    exito   TINYINT(1) NOT NULL,
    fecha   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_intentos_usuario (usuario, fecha),
    KEY ix_intentos_ip (ip, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
