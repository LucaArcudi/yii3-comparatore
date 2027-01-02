-- LOC_ID contiene il codice comunale a sei cifre seguito dalle cinque cifre di LOC.
CREATE TABLE IF NOT EXISTS energy_locality (
    code CHAR(11) NOT NULL,
    municipality_code CHAR(6) NOT NULL,
    name VARCHAR(150) NOT NULL,
    active TINYINT(1) NOT NULL,
    import_log_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (code),
    KEY idx_energy_locality_name (active, name, municipality_code),
    KEY idx_energy_locality_town (municipality_code, active),
    CONSTRAINT fk_energy_locality_town FOREIGN KEY (municipality_code) REFERENCES energy_municipality (code),
    CONSTRAINT fk_energy_locality_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS energy_import_locality_change (
    import_log_id INT NOT NULL,
    code CHAR(11) NOT NULL,
    operation VARCHAR(16) NOT NULL,
    previous_name VARCHAR(150) NULL,
    name VARCHAR(150) NULL,
    PRIMARY KEY (import_log_id, code),
    CONSTRAINT fk_energy_locality_change_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
