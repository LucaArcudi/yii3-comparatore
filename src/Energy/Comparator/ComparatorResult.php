<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Offer\DomesticBill;
use Brick\Math\BigDecimal;

final class ComparatorResult
{
    /** @var list<ComparedOffer> */
    public array $ranked = [];
    /** @var list<ComparedOffer> */
    public array $review = [];
    /** @var list<ComparedOffer> */
    public array $unavailable = [];
    /** @var array<string,int> */
    public array $excluded = [];
    public int $cheaper = 0;
    public ?BigDecimal $lossRate = null;
    public ?BigDecimal $catalogReference = null;

    public function __construct(
        public readonly ?BigDecimal $reference,
        public readonly ?OfferQuote $current,
        public readonly ?DomesticBill $referenceBill = null,
        public readonly bool $missingDomesticRates = false,
        public readonly bool $checkManualPrices = false,
    ) {}

    public function add(ComparedOffer $offer): void
    {
        if ($offer->quote->unsupported) {
            $this->unavailable[] = $offer;
        } elseif ($offer->quote->estimate === null) {
            $this->review[] = $offer;
        } else {
            $this->ranked[] = $offer;
            if ($offer->saving?->isPositive()) {
                $this->cheaper++;
            }
        }
    }

    public function sort(): void
    {
        // I centesimi sono solo un formato di visualizzazione. A parità di costo decide il codice.
        usort($this->ranked, static function (ComparedOffer $a, ComparedOffer $b): int {
            $first = $a->quote->estimate;
            $second = $b->quote->estimate;
            return ($first !== null && $second !== null ? $first->total->compareTo($second->total) : 0)
                ?: strcmp($a->code, $b->code);
        });
        $byName = static fn(ComparedOffer $a, ComparedOffer $b): int => strcmp($a->name, $b->name) ?: strcmp($a->code, $b->code);
        usort($this->review, $byName);
        usort($this->unavailable, $byName);
    }

    /** @return list<ComparedOffer> */
    public function rows(ComparatorInput $input): array
    {
        $rows = match ($input->section) {
            'review' => $this->review,
            'unavailable' => $this->unavailable,
            default => $this->ranked,
        };
        $cheaper = $input->cheaper && $this->reference !== null && $input->section === 'ranked';
        if (!$cheaper && $input->search === '') {
            return $rows;
        }
        return array_values(array_filter($rows, static fn(ComparedOffer $row): bool =>
            (!$cheaper || $row->saving?->isPositive())
            && mb_stripos($row->name . ' ' . $row->code . ' ' . $row->seller, $input->search) !== false));
    }
}
