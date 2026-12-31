-- Le versioni delle offerte conservano già i cambi di catalogo.
-- PUN e tariffe condividono la stessa precisione, ma hanno periodi e unità distinti.
CREATE TABLE IF NOT EXISTS energy_import_price_change (
    import_log_id INT NOT NULL,
    reference_date DATE NOT NULL,
    parameter_code VARCHAR(32) NOT NULL,
    operation VARCHAR(16) NOT NULL,
    previous_amount DECIMAL(24,12) NULL,
    amount DECIMAL(24,12) NOT NULL,
    previous_source VARCHAR(16) NULL,
    source VARCHAR(16) NULL,
    PRIMARY KEY (import_log_id, reference_date, parameter_code),
    CONSTRAINT fk_energy_price_change_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS energy_import_municipality_change (
    import_log_id INT NOT NULL,
    code CHAR(6) NOT NULL,
    operation VARCHAR(16) NOT NULL,
    previous_name VARCHAR(150) NULL,
    previous_province_code CHAR(3) NULL,
    previous_province_name VARCHAR(150) NULL,
    previous_province_abbr CHAR(2) NULL,
    previous_region_code CHAR(2) NULL,
    previous_region_name VARCHAR(100) NULL,
    name VARCHAR(150) NULL,
    province_code CHAR(3) NULL,
    province_name VARCHAR(150) NULL,
    province_abbr CHAR(2) NULL,
    region_code CHAR(2) NULL,
    region_name VARCHAR(100) NULL,
    PRIMARY KEY (import_log_id, code),
    CONSTRAINT fk_energy_municipality_change_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prima della migrazione è certo solo l'ultimo valore legato a ciascun log.
-- Un nuovo passaggio non deve sovrascrivere lo storico completo.
INSERT IGNORE INTO energy_import_price_change
    (import_log_id, reference_date, parameter_code, operation, amount)
SELECT import_log_id, month_start, price_index, 'recorded', eur_per_kwh
FROM energy_market_price;

INSERT IGNORE INTO energy_import_price_change
    (import_log_id, reference_date, parameter_code, operation, amount, source)
SELECT import_log_id, edition_date, parameter_code, 'recorded', amount, source
FROM energy_tariff;

INSERT IGNORE INTO energy_import_municipality_change
    (import_log_id, code, operation, name, province_code, province_name, province_abbr, region_code, region_name)
SELECT import_log_id, code, 'recorded', name, province_code, province_name, province_abbr, region_code, region_name
FROM energy_municipality WHERE active = 1;

INSERT IGNORE INTO energy_import_municipality_change
    (import_log_id, code, operation, previous_name, previous_province_code, previous_province_name,
     previous_province_abbr, previous_region_code, previous_region_name)
SELECT import_log_id, code, 'recorded', name, province_code, province_name, province_abbr, region_code, region_name
FROM energy_municipality WHERE active = 0;

INSERT INTO core_permission_group (name, code, created_at, updated_at)
VALUES ('energy.tariff', 'ENERGY_TARIFF', NOW(), NOW()),
       ('energy.municipality', 'ENERGY_MUNICIPALITY', NOW(), NOW())
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO core_permission (group_id, name, code, weight, created_at, updated_at)
SELECT id, CONCAT(name, '.access'), CONCAT(code, '_ACCESS'), 1, NOW(), NOW()
FROM core_permission_group WHERE code IN ('ENERGY_TARIFF', 'ENERGY_MUNICIPALITY')
ON DUPLICATE KEY UPDATE group_id = VALUES(group_id), weight = VALUES(weight);

INSERT IGNORE INTO core_role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM core_role r
CROSS JOIN core_permission p
WHERE r.code = 'ADMIN' AND p.code IN ('ENERGY_TARIFF_ACCESS', 'ENERGY_MUNICIPALITY_ACCESS');
