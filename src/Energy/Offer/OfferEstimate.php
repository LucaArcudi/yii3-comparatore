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

    /** @param non-empty-list<OfferCostLine> $lines */
    public function __construct(public array $lines, public BigDecimal|BigRational|null $indexPrice)
    {
        $energy = $charges = null;
        foreach ($lines as $line) {
            if ($line->band === OfferComponent::ANNUAL) {
                $charges = ($charges ?? BigDecimal::zero())->plus($line->amount);
            } else {
                $energy = ($energy ?? BigDecimal::zero())->plus($line->amount);
            }
        }
        $this->energy = $energy;
        $this->annualCharges = $charges;
        $this->total = ($energy ?? BigDecimal::zero())->plus($charges ?? BigDecimal::zero());
    }

    public function monthlyAverage(): BigDecimal
    {
        return $this->total->dividedBy(12, 2, RoundingMode::HalfUp);
    }
}
