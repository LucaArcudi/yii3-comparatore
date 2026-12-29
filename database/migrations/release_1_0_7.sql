-- Parametri elettrici della singola edizione. Il prezzo può essere negativo (PPE).
CREATE TABLE IF NOT EXISTS energy_tariff (
    id INT NOT NULL AUTO_INCREMENT,
    edition_date DATE NOT NULL,
    parameter_code VARCHAR(32) NOT NULL,
    amount DECIMAL(24,12) NOT NULL,
    source VARCHAR(16) NOT NULL,
    import_log_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_energy_tariff_edition (edition_date, parameter_code),
    CONSTRAINT fk_energy_tariff_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
