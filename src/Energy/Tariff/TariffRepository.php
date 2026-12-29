<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class TariffRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function acquireLock(): bool
    {
        return (int) $this->db->createCommand(
            "SELECT GET_LOCK(CONCAT('energy:tariff:', LEFT(DATABASE(), 50)), 0)",
        )->queryScalar() === 1;
    }

    public function releaseLock(): void
    {
        $this->db->createCommand(
            "SELECT RELEASE_LOCK(CONCAT('energy:tariff:', LEFT(DATABASE(), 50)))",
        )->queryScalar();
    }

    public function save(TariffEntity $tariff, bool $new): void
    {
        $key = ['edition_date' => $tariff->editionDate, 'parameter_code' => $tariff->code];
        $data = [
            'amount' => (string) $tariff->amount,
            'source' => $tariff->source,
            'import_log_id' => $tariff->importLogId,
        ];
        if ($new) {
            $tariff->stampCreated(null);
            $this->db->createCommand()->insert('{{%energy_tariff}}', $key + $data + [
                'created_at' => $tariff->createdAt,
                'updated_at' => $tariff->updatedAt,
            ])->execute();
        } else {
            $tariff->stampUpdated(null);
            $this->db->createCommand()->update('{{%energy_tariff}}', $data + [
                'updated_at' => $tariff->updatedAt,
            ], $key)->execute();
        }
    }
}
