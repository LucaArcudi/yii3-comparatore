<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\OfferComponent;

final readonly class ImpactResult
{
    public ImpactAmount $total;
    public ?ImpactAmount $energy;
    public bool $hasAnnualCharge;

    /** @param list<ImpactLine> $lines */
    public function __construct(public array $lines)
    {
        $energy = [];
        foreach ($lines as $line) {
            if ($line->band !== OfferComponent::ANNUAL) {
                $energy[] = $line->amount;
            }
        }
        $this->total = ImpactAmount::sum(array_column($lines, 'amount'));
        $this->energy = $energy === [] ? null : ImpactAmount::sum($energy);
        $this->hasAnnualCharge = count($energy) < count($lines);
    }
}
