<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

final readonly class OfferEstimate
{
    public BigDecimal $total;
    public ?BigDecimal $energy;
    public ?BigDecimal $annualCharges;
    public ?BigDecimal $powerCharges;
    public ?BigDecimal $oneOffCharges;
    public ?BigDecimal $discounts;

    /**
     * @param non-empty-list<OfferCostLine> $lines
     * @param list<PriceAnomaly> $anomalies
     */
    public function __construct(
        public array $lines,
        public BigDecimal|BigRational|null $indexPrice,
        public ?DomesticBill $bill = null,
        public array $anomalies = [],
    ) {
        $energy = $charges = $power = $once = $discounts = [];
        foreach ($lines as $line) {
            match (true) {
                $line->discount => $discounts[] = $line->amount,
                $line->band === OfferComponent::ANNUAL => $charges[] = $line->amount,
                $line->band === OfferComponent::POWER => $power[] = $line->amount,
                $line->band === OfferComponent::ONCE => $once[] = $line->amount,
                default => $energy[] = $line->amount,
            };
        }
        $this->total = $bill?->total ?? BigDecimal::sum(...array_column($lines, 'amount'));
        $this->energy = $energy === [] ? null : BigDecimal::sum(...$energy);
        $this->annualCharges = $charges === [] ? null : BigDecimal::sum(...$charges);
        $this->powerCharges = $power === [] ? null : BigDecimal::sum(...$power);
        $this->oneOffCharges = $once === [] ? null : BigDecimal::sum(...$once);
        $this->discounts = $discounts === [] ? null : BigDecimal::sum(...$discounts);
    }

    public function beforeDiscountsAndOneOffs(): BigDecimal
    {
        return $this->recurringBill()?->total ?? $this->recurringSales();
    }

    public function recurringBill(): ?DomesticBill
    {
        return $this->bill?->recurring($this->recurringSales());
    }

    private function recurringSales(): BigDecimal
    {
        return ($this->bill?->sales ?? $this->total)->minus($this->discounts ?? 0)->minus($this->oneOffCharges ?? 0);
    }

    public function monthlyAverage(): BigDecimal
    {
        return $this->total->dividedBy(12, 2, RoundingMode::HalfUp);
    }
}
