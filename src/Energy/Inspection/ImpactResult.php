<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\OfferComponent;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

final readonly class ImpactResult
{
    public ImpactAmount $total;
    public ?ImpactAmount $energy;
    public ?ImpactAmount $annualCharges;

    /** @param list<ImpactLine> $lines */
    public function __construct(public array $lines, public BigDecimal|BigRational|null $indexPrice = null)
    {
        $energy = $charges = [];
        foreach ($lines as $line) {
            if ($line->band === OfferComponent::ANNUAL) {
                $charges[] = $line->amount;
            } else {
                $energy[] = $line->amount;
            }
        }
        $this->total = ImpactAmount::sum(array_column($lines, 'amount'));
        $this->energy = $energy === [] ? null : ImpactAmount::sum($energy);
        $this->annualCharges = $charges === [] ? null : ImpactAmount::sum($charges);
    }
}
