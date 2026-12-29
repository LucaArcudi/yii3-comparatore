<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\OfferReader;
use App\Energy\Tariff\TariffReader;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Data\Reader\Sort;
use Yiisoft\Db\Connection\ConnectionInterface;
use Yiisoft\Db\Expression\Expression;
use Yiisoft\Db\Query\Query;

final readonly class InspectionReader
{
    public function __construct(
        private ConnectionInterface $db,
        private OfferReader $offers,
        private InspectionComparator $comparator,
        private TariffReader $tariffs,
    ) {}

    /**
     * @param array<string, string> $filters
     * @return array{reader: QueryDataReader, counts: array<string, int>, statuses: array<int, string>, paths: array<int, list<string>>}
     */
    public function getIndex(array $filters): array
    {
        $pairs = $this->pairs($filters['from'], $filters['to']);
        if (isset($filters['code'])) {
            $pairs->andWhere(['like', 'o.code', $filters['code']]);
        }
        if (isset($filters['name'])) {
            $pairs->andWhere(['or', ['like', 'a.name', $filters['name']], ['like', 'b.name', $filters['name']]]);
        }

        $statuses = $paths = [];
        /** @var array $row */
        foreach ($this->sources(clone $pairs, $filters['from'])->each() as $row) {
            $result = $this->inspect($row);
            $id = (int) $row['id'];
            $statuses[$id] = $result->status;
            if ($result->changes !== []) {
                $paths[$id] = $result->paths();
            }
        }

        $counts = array_count_values($statuses) + array_fill_keys(InspectionResult::ALL, 0);
        $counts['review'] = 0;
        foreach (InspectionResult::REVIEW as $status) {
            $counts['review'] += $counts[$status];
        }
        $counts['changed'] = $counts['review'] + $counts['dates'];
        $counts['all'] = count($statuses);
        $counts['common'] = $counts['unchanged'] + $counts['changed'];
        $counts['before'] = $counts['common'] + $counts['removed'];
        $counts['after'] = $counts['common'] + $counts['new'] + $counts['returned'];

        $filter = $filters['status'] ?? 'review';
        if ($filter !== 'all') {
            $wanted = match ($filter) {
                'review' => InspectionResult::REVIEW,
                'changed' => InspectionResult::CHANGED,
                default => [$filter],
            };
            $pairs->andWhere(['in', 'o.id', array_keys(array_intersect($statuses, $wanted))]);
        }

        $reader = new QueryDataReader(
            query: $pairs->select([
                'o.id', 'o.code', 'name' => new Expression('COALESCE(b.name, a.name)'),
                'before_end' => 'a.valid_to', 'after_end' => 'b.valid_to',
            ]),
            sort: Sort::only(['name', 'code'])->withOrderString('name,code'),
            fieldMapper: ['code' => 'o.code'],
        );

        return ['reader' => $reader, 'counts' => $counts, 'statuses' => $statuses, 'paths' => $paths];
    }

    public function getView(int $id, string $from, string $to): ?array
    {
        $pairs = $this->pairs($from, $to)->andWhere(['o.id' => $id]);
        $row = $this->sources($pairs, $from)->addSelect([
            'o.code', 'before_id' => 'a.version_id', 'after_id' => 'b.version_id',
            // Nel solo dettaglio servono anche le quote invariate e le regole presenti nell'XML.
            'before_xml' => 'a.source_xml', 'after_xml' => 'b.source_xml',
            'before_name' => 'a.name', 'after_name' => 'b.name',
            'before_start' => 'a.valid_from', 'after_start' => 'b.valid_from',
            'before_end' => 'a.valid_to', 'after_end' => 'b.valid_to',
        ])->one();
        if (!is_array($row)) {
            return null;
        }
        $row['result'] = $this->inspect($row);
        $row['simulation'] = $row['before_xml'] !== null && $row['after_xml'] !== null
            ? ImpactSimulation::fromVersions((string) $row['before_xml'], (string) $row['after_xml'], $this->tariffs->forEdition($to))
            : null;
        unset($row['before_xml'], $row['after_xml']);

        return $row;
    }

    private function pairs(string $from, string $to): Query
    {
        // L'anagrafica ha una chiave univoca per COD_OFFERTA, anche dopo un rientro.
        $before = $this->offers->atEdition($from, includeSource: true);
        $after = $this->offers->atEdition($to, includeSource: true);

        return (new Query($this->db))
            ->from(['o' => '{{%energy_offer}}'])
            ->leftJoin(['a' => $before], 'a.id = o.id')
            ->leftJoin(['b' => $after], 'b.id = o.id')
            ->where('a.id IS NOT NULL OR b.id IS NOT NULL');
    }

    private function sources(Query $pairs, string $from): Query
    {
        $earlier = (new Query($this->db))
            ->select(['v.offer_id'])
            ->from(['v' => '{{%energy_offer_version}}'])
            ->innerJoin(['c' => '{{%energy_catalog}}'], 'c.id = v.from_catalog_id')
            ->where(['<', 'c.edition_date', $from])
            ->groupBy('v.offer_id');

        // Restituisce i frammenti XML solo per codici comuni con impronte diverse.
        return $pairs->leftJoin(['earlier' => $earlier], 'earlier.offer_id = o.id')
            ->select([
                'o.id', 'seen' => 'earlier.offer_id',
                'before_hash' => 'a.content_hash', 'after_hash' => 'b.content_hash',
                'before_xml' => new Expression('IF(a.content_hash <> b.content_hash, a.source_xml, NULL)'),
                'after_xml' => new Expression('IF(a.content_hash <> b.content_hash, b.source_xml, NULL)'),
            ]);
    }

    private function inspect(array $row): InspectionResult
    {
        if ($row['before_hash'] === null) {
            return new InspectionResult($row['seen'] === null ? 'new' : 'returned');
        }
        if ($row['after_hash'] === null) {
            return new InspectionResult('removed');
        }
        if ($row['before_hash'] === $row['after_hash']) {
            return new InspectionResult('unchanged');
        }

        return InspectionResult::modified($this->comparator->changes((string) $row['before_xml'], (string) $row['after_xml']));
    }
}
