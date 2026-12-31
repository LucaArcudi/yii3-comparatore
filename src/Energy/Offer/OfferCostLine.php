<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

final readonly class OfferCostLine
{
    public BigDecimal $amount;

    /**
     * Il nome è nullo per la quota dell'indice, distinta dallo spread del venditore.
     * @param list<BigDecimal> $declaredRates Prezzi XML attivi prima della ponderazione.
     */
    public function __construct(
        public ?string $component,
        public string $band,
        public BigDecimal|BigRational $rate,
        ConsumptionProfile $profile,
        public bool $discount = false,
        public bool $weighted = false,
        public ?string $tariff = null,
        public ?BigDecimal $adjustedKwh = null,
        public ?string $area = null,
        public array $declaredRates = [],
    ) {
        $cost = match ($band) {
            OfferComponent::ANNUAL, OfferComponent::ONCE => $rate,
            OfferComponent::POWER => $rate->multipliedBy($profile->power ?? throw new InvalidArgumentException('Manca la potenza impegnata.')),
            default => $rate->multipliedBy($adjustedKwh ?? $profile->kwh($band)),
        };
        // Moltiplica la media storica prima di arrotondare ai 12 decimali del prezzo più 3 dei kWh.
        $this->amount = $cost instanceof BigRational ? $cost->toScale(15, RoundingMode::HalfUp) : $cost;
    }
}
