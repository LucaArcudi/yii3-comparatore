<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Energy\ImportLog\ImportLogEntity;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class CatalogReader
{
    public function __construct(private ConnectionInterface $db) {}

    public function getIndex(array $filters = [], string $sort = '-edition_date'): QueryDataReader
    {
        $query = $this->baseQuery();
        if (isset($filters['edition_date'])) {
            $query->andWhere(['c.edition_date' => $filters['edition_date']]);
        }
        if (isset($filters['file_name'])) {
            $query->andWhere(['like', 'c.file_name', (string) $filters['file_name']]);
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only(['edition_date', 'file_name', 'read_count', 'created_at'])->withOrderString($sort),
            fieldMapper: ['file_name' => 'c.file_name', 'created_at' => 'c.created_at'],
        );
    }

    public function getView(int $id): ?array
    {
        $row = $this->baseQuery()->where(['c.id' => $id])->one();

        return is_array($row) ? $row : null;
    }

    /** @return list<string> */
    public function editionDates(): array
    {
        /** @var list<string> $dates */
        $dates = (new Query($this->db))
            ->select(['edition_date'])
            ->from('{{%energy_catalog}}')
            ->orderBy(['edition_date' => SORT_DESC])
            ->column();

        return $dates;
    }

    private function baseQuery(): Query
    {
        // Le riesecuzioni saltate hanno lo stesso catalog_id e non sono nuove edizioni.
        return (new Query($this->db))
            ->select(['c.id', 'c.edition_date', 'c.file_name', 'c.file_sha256', 'c.created_at', 'l.read_count', 'log_id' => 'l.id'])
            ->from(['c' => '{{%energy_catalog}}'])
            ->leftJoin(
                ['l' => '{{%energy_import_log}}'],
                'l.catalog_id = c.id AND l.status = :status',
                [':status' => ImportLogEntity::IMPORTED],
            );
    }
}
