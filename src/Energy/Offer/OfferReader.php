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
            // Una sola voce per codice, anche quando è uscito e poi rientrato.
            $latest = (new Query($this->db))
                ->select(new Expression('MAX(id)'))
                ->from('{{%energy_offer_version}}')
                ->groupBy('offer_id');
            $query = $this->versions()->andWhere(['in', 'v.id', $latest]);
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
        $versions = $this->versions()->where(['o.code' => $code])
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
