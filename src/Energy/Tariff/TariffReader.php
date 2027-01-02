<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Brick\Math\BigDecimal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class TariffReader
{
    public function __construct(private ConnectionInterface $db) {}

    /** @param array<string,string> $filters */
    public function getIndex(array $filters = []): QueryDataReader
    {
        $columns = ['edition_date', 'parameter_code', 'amount', 'source', 'updated_at'];
        $query = (new Query($this->db))->from('{{%energy_tariff}}')->select($columns);
        foreach (['edition_date', 'parameter_code', 'source'] as $name) {
            if (isset($filters[$name])) {
                $query->andWhere([$name => $filters[$name]]);
            }
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only($columns)->withOrderString('-edition_date,parameter_code'),
        );
    }

    /** @return array<string,string> */
    public function parameters(): array
    {
        /** @var list<string> $codes */
        $codes = (new Query($this->db))->from('{{%energy_tariff}}')->select(['parameter_code'])
            ->distinct()->orderBy(['parameter_code' => SORT_ASC])->column();
        return array_combine($codes, array_map(strtoupper(...), $codes));
    }

    public function forEdition(string $date): TariffRates
    {
        $rows = (new Query($this->db))->from('{{%energy_tariff}}')
            ->select(['parameter_code', 'amount', 'source'])
            ->where(['edition_date' => $date])->all();
        $values = $supplements = [];
        /** @var array{parameter_code:string, amount:string, source:string} $row */
        foreach ($rows as $row) {
            $code = $row['parameter_code'];
            $values[$code] = BigDecimal::of($row['amount'])->strippedOfTrailingZeros();
            if ($row['source'] !== TariffEntity::PORTAL) {
                $supplements[$code] = $row['source'];
            }
        }
        $changed = $supplements !== [] && $this->capacitySeriesChanged($date, $values);
        return new TariffRates($date, $values, $supplements, $changed);
    }

    /**
     * Il Portale può anticipare il trimestre successivo nel CSV giornaliero.
     * Se cambiano tutti e tre i mesi della capacità, PD e PPE esterne richiedono verifica.
     *
     * @param array<string,BigDecimal> $values
     */
    private function capacitySeriesChanged(string $date, array $values): bool
    {
        $month = (int) substr($date, 5, 2);
        $start = sprintf('%s-%02d-01', substr($date, 0, 4), 1 + 3 * intdiv($month - 1, 3));
        $codes = ['cpty_mrkt_1', 'cpty_mrkt_2', 'cpty_mrkt_3'];
        /** @var list<array{edition_date:string, parameter_code:string, amount:string}> $first */
        $first = (new Query($this->db))->from('{{%energy_tariff}}')
            ->select(['edition_date', 'parameter_code', 'amount'])
            ->where(['parameter_code' => $codes])
            ->andWhere(['>=', 'edition_date', $start])->andWhere(['<', 'edition_date', $date])
            ->orderBy(['edition_date' => SORT_ASC])->limit(3)->all();
        if (count($first) !== 3 || count(array_unique(array_column($first, 'edition_date'))) !== 1) {
            return false;
        }
        foreach ($first as $row) {
            $code = $row['parameter_code'];
            if (!isset($values[$code]) || $values[$code]->isEqualTo($row['amount'])) {
                return false;
            }
        }
        return true;
    }

    /** @return list<string> Edizioni del cron ancora incomplete, oltre alla più recente. */
    public function pending(): array
    {
        /** @var list<string> $catalogs */
        $catalogs = (new Query($this->db))->from('{{%energy_catalog}}')->select(['edition_date'])
            ->where(['is_backfill' => 0])->orderBy(['edition_date' => SORT_DESC])->column();
        if ($catalogs === []) {
            return [];
        }
        $expected = ['pd', 'ppe', 'lambda', ...TariffRates::DOMESTIC];
        $imported = (new Query($this->db))->from('{{%energy_tariff}}')->select(['edition_date'])
            ->where(['parameter_code' => $expected])->groupBy(['edition_date'])
            ->having('COUNT(*) = ' . count($expected))->column();

        $latest = array_shift($catalogs);
        return [$latest, ...array_diff($catalogs, $imported)];
    }
}
