<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Expression\Expression;
use Yiisoft\Db\Query\Query;

final readonly class OfferReader
{
    public function __construct(private ConnectionInterface $db) {}

    public function getIndex(array $filters = [], string $sort = 'name'): QueryDataReader
    {
        $edition = (string) ($filters['edition'] ?? '');
        if ($edition === '') {
            $query = $this->versions()->andWhere(['v.until_catalog_id' => null]);
        } elseif ($edition === 'all' || $edition === 'removed') {
            // Le versioni storiche hanno ID maggiori di quelle caricate prima.
            $latest = (new Query($this->db))
                ->select(['v.offer_id', 'last_date' => new Expression('MAX(c.edition_date)')])
                ->from(['v' => '{{%energy_offer_version}}'])
                ->innerJoin(['c' => '{{%energy_catalog}}'], 'c.id = v.from_catalog_id')
                ->groupBy('v.offer_id');
            $query = $this->versions()->innerJoin(
                ['last_seen' => $latest],
                'last_seen.offer_id = o.id AND last_seen.last_date = first_seen.edition_date',
            );
            if ($edition === 'removed') {
                $query->andWhere(['not', ['v.until_catalog_id' => null]]);
            }
        } else {
            $query = $this->atEdition($edition);
        }

        foreach (['code' => 'o.code', 'name' => 'v.name', 'seller_vat' => 'v.seller_vat'] as $name => $column) {
            if (isset($filters[$name])) {
                $query->andWhere(['like', $column, (string) $filters[$name]]);
            }
        }
        foreach (['customer_type', 'offer_type'] as $field) {
            if (isset($filters[$field])) {
                $query->andWhere(['v.' . $field => $filters[$field]]);
            }
        }
        if (isset($filters['valid_on'])) {
            $day = (string) $filters['valid_on'];
            $query->andWhere(['<=', 'v.valid_from', $day . ' 23:59:59'])
                ->andWhere(['>=', 'v.valid_to', $day . ' 00:00:00']);
        }

        return new QueryDataReader(
            query: $query,
            sort: Sort::only(['name', 'code', 'seller_vat', 'customer_type', 'offer_type', 'valid_to'])->withOrderString($sort),
        );
    }

    // Una versione invariata può coprire più edizioni. La fine è esclusiva.
    public function atEdition(string $date, bool $includeSource = false): Query
    {
        $query = $this->versions()
            ->innerJoin(['c' => '{{%energy_catalog}}'], 'first_seen.edition_date <= c.edition_date')
            ->andWhere(['c.edition_date' => $date])
            ->andWhere(['or', ['v.until_catalog_id' => null], 'closed.edition_date > c.edition_date']);

        return $includeSource ? $query->addSelect(['v.content_hash', 'v.source_xml']) : $query;
    }

    public function getView(int $offerId, ?int $versionId = null, ?string $edition = null): ?array
    {
        $query = $this->versions()
            ->addSelect(['v.source_xml', 'c.edition_date'])
            ->innerJoin(['c' => '{{%energy_catalog}}'], 'first_seen.edition_date <= c.edition_date')
            ->where(['o.id' => $offerId])
            ->andWhere(['or', ['v.until_catalog_id' => null], 'closed.edition_date > c.edition_date'])
            ->orderBy(['c.edition_date' => SORT_DESC])
            ->limit(1);
        if ($edition !== null) {
            $query->andWhere(['c.edition_date' => $edition]);
        }
        if ($versionId !== null) {
            $query->andWhere(['v.id' => $versionId]);
        }
        $row = $query->one();

        return is_array($row) ? $row : null;
    }

    public function history(int $offerId): QueryDataReader
    {
        return new QueryDataReader($this->versions()
            ->where(['o.id' => $offerId])
            ->orderBy(['first_seen.edition_date' => SORT_DESC]));
    }

    /** @return array<int, array> Versioni anche cessate, indicizzate per ID. */
    public function versionsByCode(string $code): array
    {
        /** @var array<int,array> $versions */
        $versions = $this->versions()->addSelect(['v.content_hash'])->where(['o.code' => $code])
            ->orderBy(['first_seen.edition_date' => SORT_DESC])
            ->indexBy('version_id')->all();
        return $versions;
    }

    /** @return iterable<array> Le date commerciali sono già espresse in ora italiana nel tracciato. */
    public function candidates(string $edition, string $now, string $customer, string $priceType): iterable
    {
        $query = $this->atEdition($edition, includeSource: true)
            ->andWhere(['v.customer_type' => $customer])
            ->andWhere(['<=', 'v.valid_from', $now])
            ->andWhere(['>=', 'v.valid_to', $now]);
        if ($priceType !== '') {
            $query->andWhere(['v.offer_type' => $priceType]);
        }

        /** @var array $row */
        foreach ($query->each() as $row) {
            yield $row;
        }
    }

    public function prices(int $versionId): QueryDataReader
    {
        return new QueryDataReader((new Query($this->db))
            ->from('{{%energy_offer_price}}')
            ->where(['version_id' => $versionId])
            ->orderBy(['id' => SORT_ASC]));
    }

    private function versions(): Query
    {
        return (new Query($this->db))
            ->select([
                'o.id', 'o.code', 'version_id' => 'v.id', 'v.name', 'v.seller_vat',
                'v.customer_type', 'v.offer_type', 'v.valid_from', 'v.valid_to',
                'observed_from' => 'first_seen.edition_date', 'observed_until' => 'closed.edition_date',
            ])
            ->from(['v' => '{{%energy_offer_version}}'])
            ->innerJoin(['o' => '{{%energy_offer}}'], 'o.id = v.offer_id')
            ->innerJoin(['first_seen' => '{{%energy_catalog}}'], 'first_seen.id = v.from_catalog_id')
            ->leftJoin(['closed' => '{{%energy_catalog}}'], 'closed.id = v.until_catalog_id');
    }

    /**
     * Per il recupero a ritroso, tutte le versioni presenti alla prima data iniziano in tale edizione.
     *
     * @return array<array-key, array{id: int, versionId: int, hash: string, start: string, end: string}>
     */
    public function versionsForImport(?int $firstCatalogId = null): array
    {
        /** @var list<array{id: int|string, code: string, seller_vat: string, version_id: int|string, content_hash: string, valid_from: string, valid_to: string}> $rows */
        $rows = (new Query($this->db))
            ->select(['o.id', 'o.code', 'o.seller_vat', 'version_id' => 'v.id', 'v.content_hash', 'v.valid_from', 'v.valid_to'])
            ->from(['o' => '{{%energy_offer}}'])
            ->innerJoin(['v' => '{{%energy_offer_version}}'], 'v.offer_id = o.id')
            ->where($firstCatalogId === null ? ['v.until_catalog_id' => null] : ['v.from_catalog_id' => $firstCatalogId])
            ->all();

        $index = [];
        foreach ($rows as $row) {
            $index[OfferEntity::key($row['code'], $row['seller_vat'])] = [
                'id' => (int) $row['id'],
                'versionId' => (int) $row['version_id'],
                'hash' => $row['content_hash'],
                'start' => substr($row['valid_from'], 0, 10),
                'end' => substr($row['valid_to'], 0, 10),
            ];
        }

        return $index;
    }
}
