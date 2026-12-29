<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class MunicipalityRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function acquireLock(): bool
    {
        return (int) $this->db->createCommand(
            "SELECT GET_LOCK(CONCAT('energy:istat:', LEFT(DATABASE(), 50)), 0)",
        )->queryScalar() === 1;
    }

    public function releaseLock(): void
    {
        $this->db->createCommand(
            "SELECT RELEASE_LOCK(CONCAT('energy:istat:', LEFT(DATABASE(), 50)))",
        )->queryScalar();
    }

    /** @return array<array-key,true> */
    public function retired(): array
    {
        /** @var list<string> $codes */
        $codes = (new Query($this->db))->from('{{%energy_municipality}}')
            ->select(['code'])->where(['active' => 0])->column();

        return array_fill_keys($codes, true);
    }

    /** @param list<MunicipalityEntity> $new */
    public function insert(array $new, int $logId): void
    {
        foreach (array_chunk($new, 400) as $batch) {
            $rows = [];
            foreach ($batch as $town) {
                $town->stampCreated(null);
                $rows[] = $this->values($town, $logId) + ['code' => $town->code, 'created_at' => $town->createdAt];
            }
            $this->db->createCommand()->insertBatch('{{%energy_municipality}}', $rows)->execute();
        }
    }

    public function update(MunicipalityEntity $town, int $logId): void
    {
        $town->stampUpdated(null);
        $this->db->createCommand()->update('{{%energy_municipality}}', $this->values($town, $logId), ['code' => $town->code])->execute();
    }

    /** @param list<string> $codes */
    public function retire(array $codes, int $logId): void
    {
        if ($codes !== []) {
            $this->db->createCommand()->update('{{%energy_municipality}}', [
                'active' => 0,
                'updated_at' => date('Y-m-d H:i:s'),
                'import_log_id' => $logId,
            ], ['code' => $codes])->execute();
        }
    }

    private function values(MunicipalityEntity $town, int $logId): array
    {
        return [
            'name' => $town->name,
            'province_code' => $town->provinceCode,
            'province_name' => $town->provinceName,
            'province_abbr' => $town->provinceAbbr,
            'region_code' => $town->regionCode,
            'region_name' => $town->regionName,
            'active' => 1,
            'import_log_id' => $logId,
            'updated_at' => $town->updatedAt,
        ];
    }
}
