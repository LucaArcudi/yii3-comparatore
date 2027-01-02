<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Expression\Expression;
use Yiisoft\Db\Query\Query;

final readonly class ImportChangeReader
{
    public function __construct(private ConnectionInterface $db) {}

    /** @param array<string,string> $filters */
    public function getIndex(array $log, array $filters = []): QueryDataReader
    {
        $type = (string) $log['import_type'];
        $query = $type === ImportLogEntity::CATALOG
            ? $this->offers((int) $log['catalog_id'], (string) $log['edition_date'])
            : $this->stored($log);
        if (in_array($type, [ImportLogEntity::CATALOG, ImportLogEntity::ISTAT, ImportLogEntity::LOCALITY], true)) {
            $columns = ['code', 'previous_name', 'name'];
            $order = 'code';
        } else {
            $columns = ['parameter_code', 'reference_date', 'previous_amount', 'amount', 'previous_source', 'source'];
            $order = $type === ImportLogEntity::PUN ? '-reference_date' : 'parameter_code';
        }
        if (isset($filters['operation'])) {
            $query->andWhere(['operation' => $filters['operation']]);
        }
        if (isset($filters['search'])) {
            $value = $filters['search'];
            $query->andWhere(match ($type) {
                ImportLogEntity::PUN => ['like', 'reference_date', $value],
                ImportLogEntity::TARIFF => ['like', 'parameter_code', $value],
                default => ['or', ['like', 'code', $value], ['like', 'previous_name', $value], ['like', 'name', $value]],
            });
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only(['operation', ...$columns])->withOrderString($order),
        );
    }

    /** Null per le esecuzioni con storico completo, zero se tutti i valori originari sono stati sovrascritti. */
    public function recoveredCount(array $log): ?int
    {
        if ($log['import_type'] === ImportLogEntity::CATALOG
            || $this->stored($log)->andWhere(['<>', 'operation', 'recorded'])->exists()) {
            return null;
        }

        return (int) $this->stored($log)->count();
    }

    private function stored(array $log): Query
    {
        $table = match ($log['import_type']) {
            ImportLogEntity::ISTAT => '{{%energy_import_municipality_change}}',
            ImportLogEntity::LOCALITY => '{{%energy_import_locality_change}}',
            default => '{{%energy_import_price_change}}',
        };

        return (new Query($this->db))->from($table)->where(['import_log_id' => (int) $log['id']]);
    }

    private function offers(int $catalogId, string $edition): Query
    {
        // Una chiusura e un’apertura nella stessa edizione sono una sola modifica.
        $earlier = (new Query($this->db))->from(['v' => '{{%energy_offer_version}}'])
            ->innerJoin(['c' => '{{%energy_catalog}}'], 'c.id = v.from_catalog_id')
            ->select(['v.offer_id'])->where(['<', 'c.edition_date', $edition])->groupBy('v.offer_id');

        $changes = (new Query($this->db))->from(['o' => '{{%energy_offer}}'])
            ->leftJoin(['a' => '{{%energy_offer_version}}'], ['and', 'a.offer_id = o.id', ['a.until_catalog_id' => $catalogId]])
            ->leftJoin(['b' => '{{%energy_offer_version}}'], ['and', 'b.offer_id = o.id', ['b.from_catalog_id' => $catalogId]])
            ->leftJoin(['earlier' => $earlier], 'earlier.offer_id = o.id')
            ->where('a.id IS NOT NULL OR b.id IS NOT NULL')
            ->select([
                'o.id', 'o.code', 'previous_name' => 'a.name', 'name' => 'b.name',
                'previous_id' => 'a.id', 'version_id' => 'b.id',
                'operation' => new Expression("CASE
                    WHEN b.id IS NULL THEN 'removed'
                    WHEN a.id IS NOT NULL THEN 'changed'
                    WHEN earlier.offer_id IS NOT NULL THEN 'returned'
                    ELSE 'new' END"),
            ]);

        return (new Query($this->db))->from(['changes' => $changes]);
    }
}
