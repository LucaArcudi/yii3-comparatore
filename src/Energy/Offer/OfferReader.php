<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class OfferReader
{
    public function __construct(private ConnectionInterface $db) {}

    /**
     * Carica solo le offerte ancora presenti, indipendentemente dallo storico.
     *
     * @return array<array-key, array{id: int, versionId: int, hash: string}>
     */
    public function activeVersions(): array
    {
        /** @var list<array{id: int|string, code: string, version_id: int|string, content_hash: string}> $rows */
        $rows = (new Query($this->db))
            ->select(['o.id', 'o.code', 'version_id' => 'v.id', 'v.content_hash'])
            ->from(['o' => '{{%energy_offer}}'])
            ->innerJoin(['v' => '{{%energy_offer_version}}'], 'v.active_offer_id = o.id')
            ->all();

        $index = [];
        foreach ($rows as $row) {
            $index[$row['code']] = [
                'id' => (int) $row['id'],
                'versionId' => (int) $row['version_id'],
                'hash' => $row['content_hash'],
            ];
        }

        return $index;
    }
}
