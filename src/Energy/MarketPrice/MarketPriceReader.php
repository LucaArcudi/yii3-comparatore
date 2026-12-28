<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use Brick\Math\BigDecimal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class MarketPriceReader
{
    public function __construct(private ConnectionInterface $db) {}

    /** @param array<string, string> $filters */
    public function getIndex(array $filters = [], string $sort = '-month_start'): QueryDataReader
    {
        $query = $this->punQuery()->select(['month_start', 'eur_per_kwh', 'updated_at', 'import_log_id']);
        if (isset($filters['from'])) {
            $query->andWhere(['>=', 'month_start', $filters['from'] . '-01']);
        }
        if (isset($filters['to'])) {
            $query->andWhere(['<=', 'month_start', $filters['to'] . '-01']);
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only(['month_start', 'eur_per_kwh', 'updated_at'])->withOrderString($sort),
        );
    }

    /** @return list<string> */
    public function months(): array
    {
        /** @var list<string> $dates */
        $dates = $this->punQuery()->select(['month_start'])->orderBy(['month_start' => SORT_DESC])->column();

        return array_map(static fn(string $date): string => substr($date, 0, 7), $dates);
    }

    public function punHistory(): PunHistory
    {
        $rows = $this->punQuery()->select(['month_start', 'eur_per_kwh'])
            ->orderBy(['month_start' => SORT_ASC])->all();
        $prices = [];
        /** @var array{month_start: string, eur_per_kwh: string} $row */
        foreach ($rows as $row) {
            $prices[substr($row['month_start'], 0, 7)] = BigDecimal::of($row['eur_per_kwh']);
        }

        return new PunHistory($prices);
    }

    private function punQuery(): Query
    {
        return (new Query($this->db))->from('{{%energy_market_price}}')
            ->where(['price_index' => MarketPriceEntity::PUN]);
    }
}
