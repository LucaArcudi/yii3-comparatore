-- Lo storico mensile e i cataloghi condividono il registro di importazione.
SET @log_type_sql = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'energy_import_log' AND column_name = 'import_type'),
    'DO 0',
    'ALTER TABLE energy_import_log ADD COLUMN import_type VARCHAR(16) NOT NULL DEFAULT ''catalog'', ADD INDEX idx_energy_log_type (import_type, id)'
);
PREPARE log_type_statement FROM @log_type_sql;
EXECUTE log_type_statement;
DEALLOCATE PREPARE log_type_statement;

CREATE TABLE IF NOT EXISTS energy_market_price (
    id INT NOT NULL AUTO_INCREMENT,
    price_index VARCHAR(16) NOT NULL,
    month_start DATE NOT NULL,
    eur_per_kwh DECIMAL(24,12) NOT NULL,
    import_log_id INT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_energy_market_price_month (price_index, month_start),
    CONSTRAINT chk_energy_market_price_month CHECK (DAYOFMONTH(month_start) = 1),
    CONSTRAINT fk_energy_market_price_log FOREIGN KEY (import_log_id) REFERENCES energy_import_log (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO core_permission_group (name, code, created_at, updated_at)
VALUES ('energy.market.price', 'ENERGY_MARKET_PRICE', NOW(), NOW())
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO core_permission (group_id, name, code, weight, created_at, updated_at)
SELECT id, 'energy.market.price.access', 'ENERGY_MARKET_PRICE_ACCESS', 1, NOW(), NOW()
FROM core_permission_group WHERE code = 'ENERGY_MARKET_PRICE'
ON DUPLICATE KEY UPDATE group_id = VALUES(group_id), weight = VALUES(weight);

INSERT IGNORE INTO core_role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM core_role r
CROSS JOIN core_permission p
WHERE r.code = 'ADMIN' AND p.code = 'ENERGY_MARKET_PRICE_ACCESS';
