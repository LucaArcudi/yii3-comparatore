<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class MarketPriceRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function acquireLock(): bool
    {
        return (int) $this->db->createCommand(
            "SELECT GET_LOCK(CONCAT('energy:pun:', LEFT(DATABASE(), 53)), 0)",
        )->queryScalar() === 1;
    }

    public function releaseLock(): void
    {
        $this->db->createCommand(
            "SELECT RELEASE_LOCK(CONCAT('energy:pun:', LEFT(DATABASE(), 53)))",
        )->queryScalar();
    }

    public function create(MarketPriceEntity $price): void
    {
        $price->stampCreated(null);
        $this->db->createCommand()->insert('{{%energy_market_price}}', [
            'price_index' => MarketPriceEntity::PUN,
            'month_start' => $price->monthStart,
            'eur_per_kwh' => (string) $price->eurPerKwh,
            'import_log_id' => $price->importLogId,
            'created_at' => $price->createdAt,
            'updated_at' => $price->updatedAt,
        ])->execute();
    }

    public function update(MarketPriceEntity $price): void
    {
        $price->stampUpdated(null);
        $this->db->createCommand()->update('{{%energy_market_price}}', [
            'eur_per_kwh' => (string) $price->eurPerKwh,
            'import_log_id' => $price->importLogId,
            'updated_at' => $price->updatedAt,
        ], [
            'price_index' => MarketPriceEntity::PUN,
            'month_start' => $price->monthStart,
        ])->execute();
    }
}
