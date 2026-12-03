-- 001: control de versiones del esquema.
CREATE TABLE IF NOT EXISTS version_esquema (
    version     INT UNSIGNED NOT NULL PRIMARY KEY,
    nombre      VARCHAR(150) NOT NULL,
    aplicado_en DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
