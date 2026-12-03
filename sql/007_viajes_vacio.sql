-- 007: regresos en vacío (Tijuana → León/México). Sin cliente ni carga; el tracto es obligatorio y la caja opcional.

ALTER TABLE viajes
    ADD COLUMN IF NOT EXISTS vacio TINYINT(1) NOT NULL DEFAULT 0 AFTER sigue_usa;

ALTER TABLE viajes MODIFY cliente_id INT UNSIGNED NULL;
ALTER TABLE viajes MODIFY caja_id INT UNSIGNED NULL;

-- Un viaje normal siempre lleva cliente y caja; uno en vacío siempre lleva tracto.
ALTER TABLE viajes ADD CONSTRAINT IF NOT EXISTS ck_viajes_vacio
    CHECK ((vacio = 0 AND cliente_id IS NOT NULL AND caja_id IS NOT NULL) OR (vacio = 1 AND tracto_id IS NOT NULL));
