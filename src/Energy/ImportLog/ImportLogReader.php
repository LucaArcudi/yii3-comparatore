<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Shared\Data\LocalDateFilter;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class ImportLogReader
{
    public function __construct(private ConnectionInterface $db) {}

    public function getIndex(array $filters = [], string $sort = '-id'): QueryDataReader
    {
        $query = (new Query($this->db))->from('{{%energy_import_log}}');
        if (isset($filters['import_type'])) {
            $query->andWhere(['import_type' => $filters['import_type']]);
        }
        if (isset($filters['status'])) {
            $query->andWhere(['status' => $filters['status']]);
        }
        if (isset($filters['file_name'])) {
            $query->andWhere(['like', 'file_name', (string) $filters['file_name']]);
        }

        $reader = new QueryDataReader(
            query: $query,
            sort: Sort::only(['id', 'started_at', 'import_type', 'file_name', 'status', 'read_count'])->withOrderString($sort),
        );

        if (isset($filters['started_at'])) {
            $reader = $reader->withFilter(LocalDateFilter::forUtcColumn('started_at', (string) $filters['started_at']));
        }

        return $reader;
    }

    public function getView(int $id): ?array
    {
        $row = (new Query($this->db))->from(['l' => '{{%energy_import_log}}'])
            ->leftJoin(['c' => '{{%energy_catalog}}'], 'c.id = l.catalog_id')
            ->select(['l.*', 'c.edition_date'])
            ->where(['l.id' => $id])->one();

        return is_array($row) ? $row : null;
    }
}
