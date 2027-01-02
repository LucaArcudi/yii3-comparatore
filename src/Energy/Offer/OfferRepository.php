<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Query\Query;

final readonly class OfferRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function findIdByCode(string $code, string $sellerVat): ?int
    {
        $id = (new Query($this->db))
            ->select(['id'])
            ->from('{{%energy_offer}}')
            ->where(['code' => $code, 'seller_vat' => $sellerVat])
            ->scalar();

        return is_numeric($id) ? (int) $id : null;
    }

    public function create(OfferEntity $offer): int
    {
        $offer->stampCreated(null);
        $this->db->createCommand()->insert('{{%energy_offer}}', [
            'code' => $offer->code,
            'seller_vat' => $offer->sellerVat,
            'created_at' => $offer->createdAt,
            'updated_at' => $offer->updatedAt,
        ])->execute();

        return $offer->id = (int) $this->db->getLastInsertId();
    }

    /** @param list<int> $versionIds */
    public function closeVersions(array $versionIds, int $catalogId): void
    {
        if ($versionIds === []) {
            return;
        }

        $this->db->createCommand()->update('{{%energy_offer_version}}', [
            'until_catalog_id' => $catalogId,
            'updated_at' => date('Y-m-d H:i:s'),
        ], ['id' => $versionIds, 'until_catalog_id' => null])->execute();
    }

    /** @param list<int> $versionIds */
    public function extendVersions(array $versionIds, int $catalogId): void
    {
        foreach (array_chunk($versionIds, 500) as $batch) {
            $this->db->createCommand()->update('{{%energy_offer_version}}', [
                'from_catalog_id' => $catalogId,
                'updated_at' => date('Y-m-d H:i:s'),
            ], ['id' => $batch])->execute();
        }
    }

    public function firstCatalogId(int $offerId): int
    {
        return (int) (new Query($this->db))
            ->select(['c.id'])
            ->from(['v' => '{{%energy_offer_version}}'])
            ->innerJoin(['c' => '{{%energy_catalog}}'], 'c.id = v.from_catalog_id')
            ->where(['v.offer_id' => $offerId])
            ->orderBy(['c.edition_date' => SORT_ASC])
            ->limit(1)
            ->scalar();
    }

    public function createVersion(OfferVersionEntity $version): void
    {
        $version->stampCreated(null);
        $this->db->createCommand()->insert('{{%energy_offer_version}}', [
            'offer_id' => $version->offerId,
            'from_catalog_id' => $version->fromCatalogId,
            'until_catalog_id' => $version->untilCatalogId,
            'content_hash' => $version->contentHash,
            'seller_vat' => $version->sellerVat,
            'name' => $version->name,
            'customer_type' => $version->customerType,
            'offer_type' => $version->offerType,
            'valid_from' => $version->validFrom,
            'valid_to' => $version->validTo,
            'source_xml' => $version->sourceXml,
            'created_at' => $version->createdAt,
            'updated_at' => $version->updatedAt,
        ])->execute();

        $version->id = (int) $this->db->getLastInsertId();
        $rows = [];
        foreach ($version->prices as $price) {
            $price->stampCreated(null, $version->createdAt);
            $rows[] = [
                'version_id' => $version->id,
                'kind' => $price->kind,
                'component' => $price->component,
                'component_type' => $price->componentType,
                'macro_area' => $price->macroArea,
                'price_type' => $price->priceType,
                'band' => $price->band,
                'unit' => $price->unit,
                'consumption_from' => $price->consumptionFrom,
                'consumption_to' => $price->consumptionTo,
                'amount' => $price->amount,
                'created_at' => $price->createdAt,
                'updated_at' => $price->updatedAt,
            ];
        }
        if ($rows !== []) {
            $this->db->createCommand()->insertBatch('{{%energy_offer_price}}', $rows)->execute();
        }
    }
}
