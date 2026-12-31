<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use DomainException;
use InvalidArgumentException;
use SimpleXMLElement;

/** Validità di un prezzo o di uno sconto nei primi dodici mesi di fornitura. */
final readonly class OfferPeriod
{
    private function __construct(
        public ?int $until = null,
        private ?int $months = null,
        private ?string $calendarMonth = null,
    ) {}

    public static function fromNode(SimpleXMLElement $node): ?self
    {
        if (!isset($node->PeriodoValidita)) {
            return null;
        }
        $period = $node->PeriodoValidita;
        if (count($period) !== 1 || count($period->children() ?? []) !== 1) {
            throw new DomainException('period');
        }
        if (preg_match('/^[1-9][0-9]{0,2}$/D', trim((string) $period->DURATA), $matches)) {
            return new self(months: min(12, (int) $matches[0]));
        }
        if (preg_match('/^(0[1-9]|1[0-2])$/D', trim((string) $period->MESE_VALIDITA))) {
            // In dodici mesi consecutivi ciascun mese solare ricorre una sola volta.
            return new self(months: 1, calendarMonth: trim((string) $period->MESE_VALIDITA));
        }
        if (preg_match('~^(0[1-9]|1[0-2])/([1-9][0-9]{3})$~D', trim((string) $period->VALIDO_FINO), $matches)) {
            return new self(until: (int) $matches[2] * 12 + (int) $matches[1]);
        }
        throw new DomainException('period');
    }

    /** Distingue due promozioni di un mese applicate in mesi diversi. */
    public function identity(): array
    {
        return [$this->until, $this->months, $this->calendarMonth];
    }

    public function months(?string $startMonth): int
    {
        if ($this->months !== null) {
            return $this->months;
        }
        if ($this->until === null || $startMonth === null || !preg_match('/^([1-9][0-9]{3})-(0[1-9]|1[0-2])$/D', $startMonth, $matches)) {
            throw new InvalidArgumentException('Mese di attivazione non valido.');
        }
        $start = (int) $matches[1] * 12 + (int) $matches[2];
        return max(0, min(12, $this->until - $start + 1));
    }
}
