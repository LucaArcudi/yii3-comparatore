<?php

declare(strict_types=1);

namespace App\Energy\Comparison;

use InvalidArgumentException;

final readonly class Offer
{
    // Prezzo in millesimi di euro. Canone e sconto in centesimi.
    public function __construct(
        public string $name,
        public int $milliEuroPerKwh,
        public int $monthlyFeeCents,
        public int $firstYearCreditCents = 0,
    ) {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Il nome dell’offerta è obbligatorio.');
        }
        if ($milliEuroPerKwh < 0 || $milliEuroPerKwh > 10_000 || $monthlyFeeCents < 0 || $monthlyFeeCents > 100_000) {
            throw new InvalidArgumentException('Prezzo o quota fissa fuori dai limiti della simulazione.');
        }
        if ($firstYearCreditCents < 0 || $firstYearCreditCents > 12 * $monthlyFeeCents) {
            throw new InvalidArgumentException('Lo sconto deve essere compreso tra zero e la quota fissa annua.');
        }
    }

    public function quote(ComparisonInput $input): Quote
    {
        // Arrotondamento annuale al centesimo, con mezzo centesimo per eccesso.
        $annualEnergy = intdiv($input->annualKwh * $this->milliEuroPerKwh + 5, 10);

        return new Quote(
            $this->name,
            $annualEnergy * intdiv($input->months, 12),
            $this->monthlyFeeCents * $input->months,
            $this->firstYearCreditCents, // Una sola volta anche su due anni.
        );
    }
}
