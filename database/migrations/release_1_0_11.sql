-- Nei cataloghi storici più venditori possono usare lo stesso COD_OFFERTA.
SET @energy_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'energy_offer' AND column_name = 'seller_vat'),
    'DO 0',
    'ALTER TABLE energy_offer ADD COLUMN seller_vat VARCHAR(16) NOT NULL DEFAULT '''' AFTER code'
);
PREPARE energy_statement FROM @energy_ddl;
EXECUTE energy_statement;
DEALLOCATE PREPARE energy_statement;

UPDATE energy_offer o
SET o.seller_vat = (
    SELECT v.seller_vat FROM energy_offer_version v
    JOIN energy_catalog c ON c.id = v.from_catalog_id
    WHERE v.offer_id = o.id ORDER BY c.edition_date DESC LIMIT 1
)
WHERE o.seller_vat = '' AND EXISTS (SELECT 1 FROM energy_offer_version v WHERE v.offer_id = o.id);

SET @energy_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.statistics
            WHERE table_schema = DATABASE() AND table_name = 'energy_offer' AND index_name = 'uq_energy_offer_seller'),
    'DO 0',
    'ALTER TABLE energy_offer DROP INDEX uq_energy_offer_code, ADD UNIQUE KEY uq_energy_offer_seller (code, seller_vat)'
);
PREPARE energy_statement FROM @energy_ddl;
EXECUTE energy_statement;
DEALLOCATE PREPARE energy_statement;

-- Non accodare anni di CSV storici al cron delle tariffe correnti.
SET @energy_ddl = IF(
    EXISTS (SELECT 1 FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'energy_catalog' AND column_name = 'is_backfill'),
    'DO 0',
    'ALTER TABLE energy_catalog ADD COLUMN is_backfill TINYINT(1) NOT NULL DEFAULT 0'
);
PREPARE energy_statement FROM @energy_ddl;
EXECUTE energy_statement;
DEALLOCATE PREPARE energy_statement;
