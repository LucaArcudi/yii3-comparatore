<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use DomainException;
use SimpleXMLElement;

/** Un intervallo XML di una fascia. Gli estremi di consumo sono espressi in kWh annui. */
final readonly class OfferRate
{
    private function __construct(
        public BigDecimal $price,
        public ?OfferPeriod $period,
        public ?int $from,
        public ?int $to,
    ) {}

    public static function fromPrice(OfferPriceEntity $price, SimpleXMLElement $interval): self
    {
        $from = self::threshold($price->consumptionFrom);
        $to = self::threshold($price->consumptionTo);
        if ($to !== null && ($to === 0 || $to < ($from ?? 0))) {
            throw new DomainException('tier');
        }
        return new self(BigDecimal::of($price->amount), OfferPeriod::fromNode($interval), $from, $to);
    }

    private static function threshold(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        if (!preg_match('/^[0-9]{1,12}(?:\.0+)?$/D', $value)) {
            throw new DomainException('tier');
        }
        return (int) $value;
    }

    public function hasTier(): bool
    {
        return $this->from !== null || $this->to !== null;
    }

    /**
     * @param non-empty-list<self> $rates
     * @return non-empty-list<self>
     */
    public static function ordered(array $rates): array
    {
        $base = null;
        $steps = [];
        $deadlines = [];
        foreach ($rates as $rate) {
            if (!$rate->hasTier() && $rate->period === null) {
                if ($base !== null) {
                    throw new DomainException('bands');
                }
                $base = $rate;
            } elseif ($rate->hasTier()) {
                $steps[] = $rate;
            } else {
                $deadline = $rate->period?->until ?? 0;
                if (isset($deadlines[$deadline])) {
                    throw new DomainException('period');
                }
                $deadlines[$deadline] = $rate;
            }
        }
        if ($base === null) {
            throw new DomainException($steps === [] ? 'period' : 'tier');
        }
        if ($deadlines !== []) {
            if ($steps !== [] || (isset($deadlines[0]) && count($deadlines) > 1)) {
                throw new DomainException('period');
            }
            ksort($deadlines);
            return [$base, ...array_values($deadlines)];
        }

        usort($steps, static fn(self $a, self $b): int => $a->from <=> $b->from);
        $previous = 0;
        foreach ($steps as $step) {
            if ($step->lowerBound() < $previous) {
                throw new DomainException('tier');
            }
            $previous = $step->to ?? PHP_INT_MAX;
        }
        return [$base, ...$steps];
    }

    /**
     * Il prezzo base copre solo i kWh o i mesi residui. La media ponderata mantiene una riga
     * per fascia anche quando cambiano le soglie tra due edizioni.
     *
     * @param non-empty-list<self> $rates
     */
    public static function effective(array $rates, ConsumptionProfile $profile, bool $perKwh): BigDecimal|BigRational
    {
        return self::applied($rates, $profile, $perKwh)[0];
    }

    /**
     * Il controllo delle unità deve vedere anche i prezzi che incidono su pochi mesi o kWh.
     * @param non-empty-list<self> $rates
     * @return array{BigDecimal|BigRational,list<BigDecimal>} Prezzo effettivo e prezzi di origine utilizzati.
     */
    public static function applied(array $rates, ConsumptionProfile $profile, bool $perKwh): array
    {
        $base = $rates[0]->price;
        if (count($rates) === 1) {
            return [$base, [$base]];
        }

        $prices = [];
        $remaining = BigRational::one();
        $price = BigRational::zero();
        $total = $profile->kwh();
        $elapsed = 0;
        foreach (array_slice($rates, 1) as $rate) {
            $months = $rate->period?->months($profile->startMonth) ?? 12;
            $share = $rate->hasTier() ? $rate->tierShare($total, $perKwh) : BigRational::one();
            if (!$rate->hasTier() && $rate->period?->until !== null) {
                $end = $months;
                $months -= $elapsed;
                $elapsed = $end;
            }
            if ($months === 0 || $share->isZero()) {
                continue;
            }
            $weight = $share->multipliedBy($months)->dividedBy(12);
            $remaining = $remaining->minus($weight);
            $price = $price->plus($weight->multipliedBy($rate->price));
            $prices[] = $rate->price;
        }
        if ($remaining->isPositive()) {
            $price = $price->plus($remaining->multipliedBy($base));
            $prices[] = $base;
        }
        return [$price, $prices];
    }

    // Il tracciato usa ad esempio 0–2200 e 2201–... Anche i decimali oltre 2200 vanno al secondo prezzo.
    private function lowerBound(): int
    {
        return max(0, ($this->from ?? 0) - 1);
    }

    /** Una quota fissa si applica per intero. I kWh si ripartiscono in proporzione tra le fasce. */
    private function tierShare(BigDecimal $total, bool $perKwh): BigRational
    {
        if (!$perKwh) {
            $inside = (($this->from ?? 0) === 0 || $total->isGreaterThan($this->lowerBound()))
                && ($this->to === null || $total->isLessThanOrEqualTo($this->to));
            return $inside ? BigRational::one() : BigRational::zero();
        }
        $end = $this->to !== null && $total->isGreaterThan($this->to) ? BigDecimal::of($this->to) : $total;
        $used = $end->minus($this->lowerBound());
        return $used->isPositive() ? $used->toBigRational()->dividedBy($total) : BigRational::zero();
    }
}
