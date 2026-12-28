<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

final readonly class OfferCostLine
{
    public BigDecimal $amount;

    /** Il nome è nullo per la quota dell'indice, distinta dallo spread del venditore. */
    public function __construct(
        public ?string $component,
        public string $band,
        public BigDecimal|BigRational $rate,
        ConsumptionProfile $profile,
    ) {
        $cost = $band === OfferComponent::ANNUAL ? $rate : $rate->multipliedBy($profile->kwh($band));
        // Moltiplica la media storica prima di arrotondare ai 12 decimali del prezzo più 3 dei kWh.
        $this->amount = $cost instanceof BigRational ? $cost->toScale(15, RoundingMode::HalfUp) : $cost;
    }
}
