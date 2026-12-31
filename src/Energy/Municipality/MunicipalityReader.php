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

    public function find(string $code): ?MunicipalityEntity
    {
        $row = $this->municipalities()->where(['active' => 1, 'code' => $code])->one();

        return is_array($row) ? $this->entity($row) : null;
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
