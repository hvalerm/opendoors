CREATE TABLE sesiones_persistentes (
    selector CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    validadorHash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    anteriorHash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL,
    anteriorHasta BIGINT DEFAULT NULL,
    idCuenta BIGINT NOT NULL,
    vence BIGINT NOT NULL,
    csrf CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    PRIMARY KEY (selector),
    KEY sesiones_persistentes_cuenta (idCuenta)
) ENGINE=InnoDB;
