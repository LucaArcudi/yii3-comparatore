<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class LocalityRepository
{
    public function __construct(private ConnectionInterface $db) {}

    /** @return array<array-key,string> */
    public function names(bool $active): array
    {
        $names = [];
        $query = (new Query($this->db))->from('{{%energy_locality}}')
            ->select(['code', 'name'])->where(['active' => (int) $active]);
        /** @var array $row */
        foreach ($query->each() as $row) {
            $names[(string) $row['code']] = (string) $row['name'];
        }
        return $names;
    }

    /** @param list<LocalityEntity> $places */
    public function insert(array $places, int $logId): void
    {
        foreach (array_chunk($places, 400) as $batch) {
            $rows = [];
            foreach ($batch as $place) {
                $place->stampCreated(null);
                $rows[] = [
                    'code' => $place->code, 'municipality_code' => $place->municipalityCode,
                    'name' => $place->name, 'active' => 1, 'import_log_id' => $logId,
                    'created_at' => $place->createdAt, 'updated_at' => $place->updatedAt,
                ];
            }
            $this->db->createCommand()->insertBatch('{{%energy_locality}}', $rows)->execute();
        }
    }

    public function update(LocalityEntity $place, int $logId): void
    {
        $place->stampUpdated(null);
        $this->db->createCommand()->update('{{%energy_locality}}', [
            'name' => $place->name, 'active' => 1, 'import_log_id' => $logId, 'updated_at' => $place->updatedAt,
        ], ['code' => $place->code])->execute();
    }

    /** @param list<string> $codes */
    public function retire(array $codes, int $logId): void
    {
        foreach (array_chunk($codes, 400) as $batch) {
            $this->db->createCommand()->update('{{%energy_locality}}', [
                'active' => 0, 'import_log_id' => $logId, 'updated_at' => date('Y-m-d H:i:s'),
            ], ['code' => $batch])->execute();
        }
    }
}
