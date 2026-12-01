-- Ejecutar una sola vez en la base empresas, antes de desplegar ambos proyectos.
-- No ejecutar si versionSesion ya existe.
ALTER TABLE cuentas
    ADD COLUMN versionSesion INT UNSIGNED NOT NULL DEFAULT 0;
