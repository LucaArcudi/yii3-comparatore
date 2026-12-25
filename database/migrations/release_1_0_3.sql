-- Portale Offerte, energia elettrica del mercato libero.
CREATE TABLE IF NOT EXISTS energy_catalog (
    id INT NOT NULL AUTO_INCREMENT,
    edition_date DATE NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_sha256 CHAR(64) CHARACTER SET ascii NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_energy_catalog_date (edition_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS energy_offer (
    id INT NOT NULL AUTO_INCREMENT,
    code VARCHAR(64) COLLATE utf8mb4_bin NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_energy_offer_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- L'intervallo comprende il catalogo iniziale ed esclude quello di chiusura.
-- La validità commerciale è indipendente dalle date di osservazione.
CREATE TABLE IF NOT EXISTS energy_offer_version (
    id INT NOT NULL AUTO_INCREMENT,
    offer_id INT NOT NULL,
    from_catalog_id INT NOT NULL,
    until_catalog_id INT NULL,
    active_offer_id INT GENERATED ALWAYS AS (IF(until_catalog_id IS NULL, offer_id, NULL)) STORED,
    content_hash CHAR(64) CHARACTER SET ascii NOT NULL,
    seller_vat VARCHAR(16) NOT NULL,
    name VARCHAR(255) NOT NULL,
    customer_type VARCHAR(8) NOT NULL,
    offer_type VARCHAR(8) NOT NULL,
    valid_from DATETIME NOT NULL,
    valid_to DATETIME NOT NULL,
    source_xml MEDIUMTEXT NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_energy_version_active (active_offer_id),
    UNIQUE KEY uq_energy_version_start (offer_id, from_catalog_id),
    CONSTRAINT fk_energy_version_offer FOREIGN KEY (offer_id) REFERENCES energy_offer (id),
    CONSTRAINT fk_energy_version_from FOREIGN KEY (from_catalog_id) REFERENCES energy_catalog (id),
    CONSTRAINT fk_energy_version_until FOREIGN KEY (until_catalog_id) REFERENCES energy_catalog (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS energy_offer_price (
    id INT NOT NULL AUTO_INCREMENT,
    version_id INT NOT NULL,
    kind VARCHAR(16) NOT NULL,
    component VARCHAR(512) NOT NULL,
    component_type VARCHAR(8) NOT NULL,
    macro_area VARCHAR(8) NULL,
    price_type VARCHAR(8) NULL,
    band VARCHAR(8) NULL,
    unit VARCHAR(8) NOT NULL,
    consumption_from DECIMAL(24,12) NULL,
    consumption_to DECIMAL(24,12) NULL,
    amount DECIMAL(24,12) NOT NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    CONSTRAINT fk_energy_price_version FOREIGN KEY (version_id) REFERENCES energy_offer_version (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS energy_import_log (
    id INT NOT NULL AUTO_INCREMENT,
    catalog_id INT NULL,
    file_name VARCHAR(255) NULL,
    file_sha256 CHAR(64) CHARACTER SET ascii NULL,
    status VARCHAR(16) NOT NULL,
    started_at DATETIME NOT NULL,
    finished_at DATETIME NULL,
    read_count INT UNSIGNED NOT NULL DEFAULT 0,
    new_count INT UNSIGNED NOT NULL DEFAULT 0,
    changed_count INT UNSIGNED NOT NULL DEFAULT 0,
    unchanged_count INT UNSIGNED NOT NULL DEFAULT 0,
    removed_count INT UNSIGNED NOT NULL DEFAULT 0,
    returned_count INT UNSIGNED NOT NULL DEFAULT 0,
    message VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    created_by INT NULL,
    updated_by INT NULL,
    PRIMARY KEY (id),
    INDEX idx_energy_import_started (started_at),
    CONSTRAINT fk_energy_log_catalog FOREIGN KEY (catalog_id) REFERENCES energy_catalog (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
