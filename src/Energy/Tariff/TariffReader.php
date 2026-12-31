<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Brick\Math\BigDecimal;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class TariffReader
{
    public function __construct(private ConnectionInterface $db) {}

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

    /** @return list<string> Ultima edizione e date prive di PD, PPE, lambda o parametri domestici. */
    public function pending(): array
    {
        /** @var list<string> $catalogs */
        $catalogs = (new Query($this->db))->from('{{%energy_catalog}}')->select(['edition_date'])
            ->orderBy(['edition_date' => SORT_DESC])->column();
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
