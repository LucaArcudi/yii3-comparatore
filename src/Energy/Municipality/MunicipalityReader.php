<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Energy\ImportLog\ImportLogEntity;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class MunicipalityReader
{
    public function __construct(private ConnectionInterface $db) {}

    /** @param array<string,string> $filters */
    public function getIndex(array $filters = []): QueryDataReader
    {
        $query = $this->municipalities()->addSelect(['active', 'updated_at']);
        if (isset($filters['municipality'])) {
            $query->andWhere(['like', ctype_digit($filters['municipality']) ? 'code' : 'name', $filters['municipality']]);
        }
        if (isset($filters['province'])) {
            $value = $filters['province'];
            $query->andWhere(mb_strlen($value) === 2 ? ['province_abbr' => $value] : ['like', 'province_name', $value]);
        }
        if (isset($filters['region'])) {
            $query->andWhere(['like', 'region_name', $filters['region']]);
        }
        if (isset($filters['active'])) {
            $query->andWhere(['active' => (int) $filters['active']]);
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only(['code', 'name', 'province_name', 'province_abbr', 'region_name', 'active', 'updated_at'])
                ->withOrderString('name,code'),
        );
    }

    public function latestCheck(): ?string
    {
        $date = (new Query($this->db))->from('{{%energy_import_log}}')
            ->where(['import_type' => ImportLogEntity::ISTAT, 'status' => [ImportLogEntity::IMPORTED, ImportLogEntity::SKIPPED]])
            ->select(['finished_at'])->orderBy(['finished_at' => SORT_DESC])->limit(1)->scalar();

        return is_string($date) ? $date : null;
    }

    public function localitiesDue(): bool
    {
        // Un cambio dei comuni rende necessario ripetere gli abbinamenti anche a parità di archivio.
        $last = (new Query($this->db))->from('{{%energy_import_log}}')
            ->select(['import_type', 'status', 'finished_at'])
            ->where(['or',
                ['import_type' => ImportLogEntity::ISTAT, 'status' => ImportLogEntity::IMPORTED],
                ['import_type' => ImportLogEntity::LOCALITY],
            ])->orderBy(['id' => SORT_DESC])->limit(1)->one();

        return is_array($last) && ($last['import_type'] === ImportLogEntity::ISTAT
            || $last['status'] === ImportLogEntity::FAILED
            || substr((string) $last['finished_at'], 0, 10) <= gmdate('Y-m-d', time() - 30 * 86400));
    }

    /** @return array<array-key,true> */
    public function activeCodes(): array
    {
        /** @var list<string> $codes */
        $codes = $this->municipalities()->select(['code'])->where(['active' => 1])->column();
        return array_fill_keys($codes, true);
    }

    public function find(string $code): ?MunicipalityEntity
    {
        $row = $this->municipalities()->where(['active' => 1, 'code' => $code])->one();

        return is_array($row) ? $this->entity($row) : null;
    }

    /** La bolletta può riportare solo il nome. Non scegliere il primo omonimo. */
    public function resolve(string $place): ?MunicipalityEntity
    {
        if (preg_match('/^[0-9]{6}$/D', $place)) {
            return $this->find($place);
        }
        $criteria = ['active' => 1, 'name' => $place];
        if (preg_match('/^(.+?)\s*\(([a-z]{2})\)$/iD', $place, $parts)) {
            $criteria['name'] = $parts[1];
            $criteria['province_abbr'] = strtoupper($parts[2]);
        }
        // La collation ordinaria equipara anche nomi distinti come Riva e Rivà.
        $name = [':placeName' => mb_strtoupper($criteria['name'])];
        /** @var list<array> $rows */
        $rows = $this->municipalities()->where($criteria)
            ->andWhere('CAST(UPPER(name) AS BINARY) = :placeName', $name)->limit(2)->all();
        if ($rows === [] && isset($criteria['province_abbr'])) {
            $codes = (new Query($this->db))->from('{{%energy_locality}}')
                ->select(['municipality_code'])->where(['active' => 1, 'name' => $criteria['name']])
                ->andWhere('CAST(UPPER(name) AS BINARY) = :placeName', $name);
            /** @var list<array> $rows */
            $rows = $this->municipalities()->where([
                'active' => 1, 'province_abbr' => $criteria['province_abbr'], 'code' => $codes,
            ])->limit(2)->all();
        }

        return count($rows) === 1 ? $this->entity($rows[0]) : null;
    }

    /**
     * La home può riconoscere una frazione senza inviare l'indirizzo letto dal PDF.
     * Un nome comunale nella stessa provincia ha sempre precedenza sulle località.
     * @return array<string,list<string>>
     */
    public function localityNames(): array
    {
        $query = (new Query($this->db))->from(['l' => '{{%energy_locality}}'])
            ->innerJoin(['m' => '{{%energy_municipality}}'], 'm.code = l.municipality_code')
            ->leftJoin(['direct' => '{{%energy_municipality}}'], 'direct.active = 1 AND direct.name = l.name
                AND direct.province_abbr = m.province_abbr AND CAST(UPPER(direct.name) AS BINARY) = CAST(UPPER(l.name) AS BINARY)')
            ->select(['l.name', 'town' => 'm.name', 'm.province_abbr'])
            ->where(['m.active' => 1, 'l.active' => 1, 'direct.code' => null]);
        $names = [];
        /** @var array{name:string,town:string,province_abbr:string} $row */
        foreach ($query->each() as $row) {
            $suffix = ' (' . $row['province_abbr'] . ')';
            $place = mb_strtoupper($row['name']) . $suffix;
            $town = $row['town'] . $suffix;
            if (!isset($names[$place]) || !in_array($town, $names[$place], true)) {
                $names[$place][] = $town;
            }
        }

        return $names;
    }

    /** @return list<string> */
    public function suggestions(string $prefix): array
    {
        $column = ctype_digit($prefix) ? 'code' : 'name';
        /** @var list<array> $rows */
        $rows = $this->municipalities()->where(['active' => 1])
            ->andWhere($column . ' LIKE :prefix', [':prefix' => addcslashes($prefix, '\\%_') . '%'])
            ->orderBy(['name' => SORT_ASC, 'province_abbr' => SORT_ASC])->limit(25)->all();

        return array_map(fn(array $row): string => $this->entity($row)->label(), $rows);
    }

    /** @return array<array-key, MunicipalityEntity> */
    public function byActivity(bool $active): array
    {
        $current = [];
        /** @var array $row */
        foreach ($this->municipalities()->where(['active' => (int) $active])->all() as $row) {
            $entity = $this->entity($row);
            $current[$entity->code] = $entity;
        }

        return $current;
    }

    private function municipalities(): Query
    {
        return (new Query($this->db))->from('{{%energy_municipality}}')
            ->select(['code', 'name', 'province_code', 'province_name', 'province_abbr', 'region_code', 'region_name']);
    }

    private function entity(array $row): MunicipalityEntity
    {
        return new MunicipalityEntity(
            (string) $row['code'],
            (string) $row['name'],
            (string) $row['province_code'],
            (string) $row['province_name'],
            (string) $row['province_abbr'],
            (string) $row['region_code'],
            (string) $row['region_name'],
        );
    }
}
