<?php

declare(strict_types=1);

use App\Energy\Comparison\Offer;
use App\Energy\Comparison\OfferComparator;

return [
    OfferComparator::class => static fn(): OfferComparator => new OfferComparator(
        new Offer('Luce Start', milliEuroPerKwh: 155, monthlyFeeCents: 900, firstYearCreditCents: 6000),
        new Offer('Luce Base', milliEuroPerKwh: 140, monthlyFeeCents: 800),
    ),
];
