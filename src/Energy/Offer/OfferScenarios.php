<?php

declare(strict_types=1);

namespace App\Energy\Offer;

/** Due ipotesi sulle sole quote fisse ancora da verificare. Nessuna delle due entra in classifica. */
final readonly class OfferScenarios
{
    public function __construct(public OfferEstimate $without, public OfferEstimate $with) {}
}
