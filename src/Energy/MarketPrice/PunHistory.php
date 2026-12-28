<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use DateTimeImmutable;

final readonly class PunHistory
{
    /** @param array<string, BigDecimal> $prices Prezzi mensili ordinati per mese crescente (AAAA-MM). */
    public function __construct(public array $prices) {}

    public function latestMonth(): ?string
    {
        return array_key_last($this->prices);
    }

    public function lastYearStart(): ?string
    {
        $months = array_keys($this->prices);
        $count = count($months);
        if ($count < 12) {
            return null;
        }
        // Con mesi distinti e ordinati, gli estremi bastano per verificare la continuità.
        $end = $months[$count - 1];
        $start = (new DateTimeImmutable($end . '-01'))->modify('-11 months')->format('Y-m');

        return $months[$count - 12] === $start ? $start : null;
    }

    /** Ogni mese ha lo stesso peso. Un mese assente invalida l'intero periodo. */
    public function average(string $from, string $to): ?BigRational
    {
        if (!isset($this->prices[$from], $this->prices[$to]) || $from > $to) {
            return null;
        }
        $sum = BigDecimal::zero();
        $count = 0;
        $cursor = new DateTimeImmutable($from . '-01');
        while ($cursor->format('Y-m') <= $to) {
            $price = $this->prices[$cursor->format('Y-m')] ?? null;
            if ($price === null) {
                return null;
            }
            $sum = $sum->plus($price);
            $count++;
            $cursor = $cursor->modify('+1 month');
        }

        // Conserva la frazione fino alla moltiplicazione per i kWh, anche per medie periodiche.
        return $sum->toBigRational()->dividedBy($count);
    }
}
