<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class CatalogRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function acquireLock(): bool
    {
        return (int) $this->db->createCommand(
            "SELECT GET_LOCK(CONCAT('energy:', LEFT(DATABASE(), 57)), 0)",
        )->queryScalar() === 1;
    }

    public function releaseLock(): void
    {
        $this->db->createCommand(
            "SELECT RELEASE_LOCK(CONCAT('energy:', LEFT(DATABASE(), 57)))",
        )->queryScalar();
    }

    public function oldestDate(): ?string
    {
        return $this->boundaryDate(SORT_ASC);
    }

    public function latestDate(): ?string
    {
        return $this->boundaryDate(SORT_DESC);
    }

    private function boundaryDate(int $order): ?string
    {
        $date = (new Query($this->db))
            ->select(['edition_date'])
            ->from('{{%energy_catalog}}')
            ->orderBy(['edition_date' => $order])
            ->limit(1)
            ->scalar();

        return is_string($date) ? $date : null;
    }

    public function findByDate(string $editionDate): ?CatalogEntity
    {
        /** @var array{id: int|string, edition_date: string, file_name: string, file_sha256: string, is_backfill: int|string}|null $row */
        $row = (new Query($this->db))
            ->from('{{%energy_catalog}}')
            ->where(['edition_date' => $editionDate])
            ->one();

        return $row === null ? null : new CatalogEntity(
            editionDate: $row['edition_date'],
            fileName: $row['file_name'],
            fileSha256: $row['file_sha256'],
            id: (int) $row['id'],
            isBackfill: (bool) $row['is_backfill'],
        );
    }

    public function create(CatalogEntity $catalog): int
    {
        $catalog->stampCreated(null);
        $this->db->createCommand()->insert('{{%energy_catalog}}', [
            'edition_date' => $catalog->editionDate,
            'file_name' => $catalog->fileName,
            'file_sha256' => $catalog->fileSha256,
            'is_backfill' => (int) $catalog->isBackfill,
            'created_at' => $catalog->createdAt,
            'updated_at' => $catalog->updatedAt,
        ])->execute();

        return $catalog->id = (int) $this->db->getLastInsertId();
    }
}
