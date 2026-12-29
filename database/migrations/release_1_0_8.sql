-- L'anagrafica corrente è indipendente dalle edizioni del Portale Offerte.
CREATE TABLE IF NOT EXISTS energy_municipality (
    code CHAR(6) NOT NULL,
    name VARCHAR(150) NOT NULL,
    province_code CHAR(3) NOT NULL,
    province_name VARCHAR(150) NOT NULL,
    province_abbr CHAR(2) NOT NULL,
    region_code CHAR(2) NOT NULL,
    region_name VARCHAR(100) NOT NULL,
    active TINYINT(1) NOT NULL,
    import_log_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (code),
    KEY idx_energy_municipality_search (active, name, province_abbr),
    CONSTRAINT fk_energy_municipality_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_permission_group (name, code, created_at, updated_at)
VALUES ('energy.comparator', 'ENERGY_COMPARATOR', NOW(), NOW())
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO core_permission (group_id, name, code, weight, created_at, updated_at)
SELECT id, 'energy.comparator.access', 'ENERGY_COMPARATOR_ACCESS', 1, NOW(), NOW()
FROM core_permission_group WHERE code = 'ENERGY_COMPARATOR'
ON DUPLICATE KEY UPDATE group_id = VALUES(group_id), weight = VALUES(weight);

INSERT IGNORE INTO core_role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM core_role r
CROSS JOIN core_permission p
WHERE r.code = 'ADMIN' AND p.code = 'ENERGY_COMPARATOR_ACCESS';
