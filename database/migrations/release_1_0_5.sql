-- Confronto delle offerte di due edizioni importate.
INSERT INTO core_permission_group (name, code, created_at, updated_at)
VALUES ('energy.inspection', 'ENERGY_INSPECTION', NOW(), NOW())
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO core_permission (group_id, name, code, weight, created_at, updated_at)
SELECT g.id, p.name, p.code, p.weight, NOW(), NOW()
FROM core_permission_group g
CROSS JOIN (
    SELECT 'energy.inspection.access' AS name, 'ENERGY_INSPECTION_ACCESS' AS code, 1 AS weight
    UNION ALL
    SELECT 'energy.inspection.view.all', 'ENERGY_INSPECTION_VIEW_ALL', 90
) p
WHERE g.code = 'ENERGY_INSPECTION'
ON DUPLICATE KEY UPDATE group_id = VALUES(group_id), weight = VALUES(weight);

INSERT IGNORE INTO core_role_permission (role_id, permission_id)
SELECT r.id, p.id
FROM core_role r
CROSS JOIN core_permission p
WHERE r.code = 'ADMIN' AND p.code IN ('ENERGY_INSPECTION_ACCESS', 'ENERGY_INSPECTION_VIEW_ALL');
