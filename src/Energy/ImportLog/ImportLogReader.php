<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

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
        if (isset($filters['status'])) {
            $query->andWhere(['status' => $filters['status']]);
        }
        if (isset($filters['started_at'])) {
            $day = (string) $filters['started_at'];
            $query->andWhere(['between', 'started_at', $day . ' 00:00:00', $day . ' 23:59:59']);
        }
        if (isset($filters['file_name'])) {
            $query->andWhere(['like', 'file_name', (string) $filters['file_name']]);
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only(['id', 'started_at', 'file_name', 'status', 'read_count'])->withOrderString($sort),
        );
    }

    public function getView(int $id): ?array
    {
        $row = (new Query($this->db))->from('{{%energy_import_log}}')->where(['id' => $id])->one();

        return is_array($row) ? $row : null;
    }
}
