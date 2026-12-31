<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\DomesticBill;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\PriceAnomaly;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

final readonly class ImpactResult
{
    public ImpactAmount $total;
    public ?ImpactAmount $energy;
    public ?ImpactAmount $annualCharges;
    public ?ImpactAmount $powerCharges;
    public ?ImpactAmount $oneOffCharges;
    public ?ImpactAmount $discounts;

    /**
     * @param list<ImpactLine> $lines
     * @param list<PriceAnomaly> $previousAnomalies
     * @param list<PriceAnomaly> $currentAnomalies
     */
    public function __construct(
        public array $lines,
        public BigDecimal|BigRational|null $indexPrice = null,
        public ?DomesticBill $previousBill = null,
        public ?DomesticBill $currentBill = null,
        public array $previousAnomalies = [],
        public array $currentAnomalies = [],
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
        $this->total = $previousBill !== null && $currentBill !== null
            ? new ImpactAmount($previousBill->total, $currentBill->total)
            : ImpactAmount::sum(array_column($lines, 'amount'));
        $this->energy = $energy === [] ? null : ImpactAmount::sum($energy);
        $this->annualCharges = $charges === [] ? null : ImpactAmount::sum($charges);
        $this->powerCharges = $power === [] ? null : ImpactAmount::sum($power);
        $this->oneOffCharges = $once === [] ? null : ImpactAmount::sum($once);
        $this->discounts = $discounts === [] ? null : ImpactAmount::sum($discounts);
    }

    public function beforeDiscountsAndOneOffs(): ImpactAmount
    {
        $sales = ImpactAmount::sum(array_values(array_filter([$this->energy, $this->annualCharges, $this->powerCharges])));
        if ($this->previousBill === null || $this->currentBill === null) {
            return $sales;
        }
        return new ImpactAmount(
            $this->previousBill->recurring($sales->before)->total,
            $this->currentBill->recurring($sales->after)->total,
        );
    }
}
