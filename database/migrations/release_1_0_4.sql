-- Consultazione del modulo Energy. Il ruolo ADMIN riceve i soli nuovi permessi.
INSERT INTO core_permission_group (name, code, created_at, updated_at)
VALUES
    ('energy.catalog', 'ENERGY_CATALOG', NOW(), NOW()),
    ('energy.offer', 'ENERGY_OFFER', NOW(), NOW()),
    ('energy.import.log', 'ENERGY_IMPORT_LOG', NOW(), NOW())
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO core_permission (group_id, name, code, weight, created_at, updated_at)
SELECT g.id, p.name, p.code, p.weight, NOW(), NOW()
FROM core_permission_group g
JOIN (
    SELECT 'ENERGY_CATALOG' AS group_code, 'energy.catalog.access' AS name, 'ENERGY_CATALOG_ACCESS' AS code, 1 AS weight
    UNION ALL
    SELECT 'ENERGY_CATALOG' AS group_code, 'energy.catalog.view.all' AS name, 'ENERGY_CATALOG_VIEW_ALL' AS code, 90 AS weight
    UNION ALL
    SELECT 'ENERGY_OFFER' AS group_code, 'energy.offer.access' AS name, 'ENERGY_OFFER_ACCESS' AS code, 1 AS weight
    UNION ALL
    SELECT 'ENERGY_OFFER' AS group_code, 'energy.offer.view.all' AS name, 'ENERGY_OFFER_VIEW_ALL' AS code, 90 AS weight
    UNION ALL
    SELECT 'ENERGY_IMPORT_LOG' AS group_code, 'energy.import.log.access' AS name, 'ENERGY_IMPORT_LOG_ACCESS' AS code, 1 AS weight
    UNION ALL
    SELECT 'ENERGY_IMPORT_LOG' AS group_code, 'energy.import.log.view.all' AS name, 'ENERGY_IMPORT_LOG_VIEW_ALL' AS code, 90 AS weight
) p ON p.group_code = g.code
ON DUPLICATE KEY UPDATE group_id = VALUES(group_id), weight = VALUES(weight);

INSERT IGNORE INTO core_role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM core_role r
CROSS JOIN core_permission p
WHERE r.code = 'ADMIN' AND p.code IN (
    'ENERGY_CATALOG_ACCESS', 'ENERGY_CATALOG_VIEW_ALL',
    'ENERGY_OFFER_ACCESS', 'ENERGY_OFFER_VIEW_ALL',
    'ENERGY_IMPORT_LOG_ACCESS', 'ENERGY_IMPORT_LOG_VIEW_ALL'
);
