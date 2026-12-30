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
        return new TariffRates($date, $values, $supplements);
    }

    /** @return list<string> Ultima edizione e date prive di PD, PPE o parametri domestici. */
    public function pending(): array
    {
        /** @var list<string> $catalogs */
        $catalogs = (new Query($this->db))->from('{{%energy_catalog}}')->select(['edition_date'])
            ->orderBy(['edition_date' => SORT_DESC])->column();
        if ($catalogs === []) {
            return [];
        }
        $expected = ['pd', 'ppe', ...TariffRates::DOMESTIC];
        $imported = (new Query($this->db))->from('{{%energy_tariff}}')->select(['edition_date'])
            ->where(['parameter_code' => $expected])->groupBy(['edition_date'])
            ->having('COUNT(*) = ' . count($expected))->column();

        $latest = array_shift($catalogs);
        return [$latest, ...array_diff($catalogs, $imported)];
    }
}
