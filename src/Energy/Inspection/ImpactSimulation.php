<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferCharges;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\OfferDescriptions;
use App\Energy\Offer\OfferDiscount;
use App\Energy\Offer\OfferIndex;
use App\Energy\Offer\OfferLimits;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationOptions;
use App\Energy\Tariff\TariffRates;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use InvalidArgumentException;
use LogicException;

final readonly class ImpactSimulation
{
    /**
     * @param list<OfferDescriptions> $descriptions
     * @param list<array{OfferComponent, OfferComponent}> $pairs
     * @param list<array{?OfferDiscount, ?OfferDiscount}> $discounts
     * @param list<OfferLimits> $limits
     * @param list<array{string, string}> $exclusions Motivo e nome della voce esclusa.
     */
    private function __construct(
        public array $descriptions,
        private array $pairs,
        public array $exclusions,
        public ?OfferIndex $index = null,
        private array $discounts = [],
        private array $limits = [],
        private OfferCharges $previousCharges = new OfferCharges(),
        private OfferCharges $currentCharges = new OfferCharges(),
    ) {}

    public static function fromVersions(string $before, string $after, ?TariffRates $tariffs = null): self
    {
        $old = OfferSimulation::fromVersion($before, $tariffs);
        $new = OfferSimulation::fromVersion($after, $tariffs);
        $descriptions = [$old->descriptions, $new->descriptions];
        if ($old->code === '' || $old->code !== $new->code) {
            return new self($descriptions, [], [['code', '']]);
        }
        if ($old->type !== $new->type) {
            return new self($descriptions, [], [['variable', '']]);
        }

        $exclusions = $old->exclusions + $new->exclusions;
        $unsupported = $exclusions['variable'] ?? $exclusions['index_invalid'] ?? null;
        if ($unsupported !== null) {
            return new self($descriptions, [], [$unsupported]);
        }
        if ($old->index !== null && $new->index !== null) {
            $reason = $old->index->incompatibility($new->index);
            if ($reason !== null) {
                return new self($descriptions, [], [[$reason, '']]);
            }
        }
        if (isset($exclusions['spread'])) {
            return new self($descriptions, [], [$exclusions['spread']]);
        }

        $pairs = [];
        $hasEnergy = false;
        $next = self::alignComponents($old, $new);
        foreach ($old->components + $next as $key => $component) {
            $a = $old->components[$key] ?? null;
            $b = $next[$key] ?? null;
            if ($a !== null && $b !== null && array_keys($a->rates) === array_keys($b->rates)) {
                $pairs[] = [$a, $b];
                $hasEnergy = $hasEnergy || $a->canPriceEnergy();
                continue;
            }
            $reason = $a === null || $b === null ? 'unmatched' : 'incompatible';
            $exclusions[$key] ??= [$reason, $component->name];
        }

        if ($old->index !== null && !$hasEnergy) {
            return new self($descriptions, [], [['spread', '']]);
        }

        $discounts = [];
        foreach ($old->discounts + $new->discounts as $key => $discount) {
            if (isset($exclusions[$key])) {
                continue;
            }
            $a = $old->discounts[$key] ?? null;
            $b = $new->discounts[$key] ?? null;
            if ($a !== null && $b !== null && $a->band !== $b->band) {
                $exclusions[$key] = ['incompatible', $discount->name];
                continue;
            }
            // Un incentivo aggiunto o rimosso incide per intero sul primo anno.
            $discounts[] = [$a, $b];
        }
        return new self(
            $descriptions,
            $pairs,
            array_values($exclusions),
            $old->index,
            $discounts,
            [$old->limits, $new->limits],
            $old->charges,
            $new->charges,
        );
    }

    /**
     * Dopo le identità esatte, abbina una voce rinominata solo se ha un unico
     * corrispondente per macroarea, opzione, unità e fasce in entrambe le versioni.
     *
     * @return array<string, OfferComponent>
     */
    private static function alignComponents(OfferSimulation $old, OfferSimulation $new): array
    {
        $next = $new->components;
        $left = $right = [];
        foreach (array_diff_key($old->components, $next, $new->exclusions) as $key => $component) {
            $left[$component->comparisonKey()][] = $key;
        }
        foreach (array_diff_key($next, $old->components, $old->exclusions) as $key => $component) {
            $right[$component->comparisonKey()][] = $key;
        }
        foreach ($left as $group => $keys) {
            if (count($keys) === 1 && count($right[$group] ?? []) === 1) {
                $newKey = $right[$group][0];
                $next[$keys[0]] = $next[$newKey];
                unset($next[$newKey]);
            }
        }
        return $next;
    }

    public function options(): SimulationOptions
    {
        $components = $discounts = [];
        foreach ($this->pairs as [$old, $new]) {
            $components[] = $old;
            $components[] = $new;
        }
        foreach ($this->discounts as [$before, $after]) {
            if ($before !== null) {
                $discounts[] = $before;
            }
            if ($after !== null) {
                $discounts[] = $after;
            }
        }
        return SimulationOptions::fromTerms($components, $discounts, $this->limits, [$this->previousCharges, $this->currentCharges]);
    }

    public function canCalculate(): bool
    {
        return $this->pairs !== [];
    }

    public function calculate(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice = null): ImpactResult
    {
        if (!$this->canCalculate()) {
            throw new LogicException('Nessuna componente confrontabile.');
        }
        if ($indexPrice !== null && (!$this->index?->allowsManualPrice() || $indexPrice->isNegative())) {
            throw new InvalidArgumentException('Valore dell’indice non ammesso per questa simulazione.');
        }

        $lines = [];
        $before = OfferComponent::costs(array_column($this->pairs, 0), $profile, $indexPrice);
        $after = OfferComponent::costs(array_column($this->pairs, 1), $profile, $indexPrice);
        foreach ($before as $position => $line) {
            $next = $after[$position];
            $amount = new ImpactAmount($line->amount, $next->amount);
            $name = $line->component;
            if ($name !== null && $next->component !== null && $name !== $next->component) {
                $name .= ' → ' . $next->component;
            }
            $lines[] = new ImpactLine($name, $line->band, $amount, weighted: $line->weighted || $next->weighted);
        }

        array_push($lines, ...$this->tariffLines($profile));
        foreach ($this->discounts as [$previous, $current]) {
            $first = $previous?->cost($profile);
            $last = $current?->cost($profile);
            $discount = $first ?? $last;
            if ($discount !== null) {
                $amount = new ImpactAmount($first?->amount ?? BigDecimal::zero(), $last?->amount ?? BigDecimal::zero());
                $lines[] = new ImpactLine($discount->component, $discount->band, $amount, discount: true, weighted: $first?->weighted || $last?->weighted);
            }
        }
        return new ImpactResult($lines, $indexPrice);
    }

    /** @return list<ImpactLine> */
    private function tariffLines(ConsumptionProfile $profile): array
    {
        $previousCosts = $this->previousCharges->costs($profile);
        $currentCosts = $this->currentCharges->costs($profile);
        $lines = [];
        foreach ($previousCosts + $currentCosts as $code => $charge) {
            $old = $previousCosts[$code] ?? null;
            $new = $currentCosts[$code] ?? null;
            // Una quota sconosciuta nella versione opposta non equivale a zero.
            if (($old === null && !$this->previousCharges->canTreatAsAbsent($code))
                || ($new === null && !$this->currentCharges->canTreatAsAbsent($code))) {
                continue;
            }
            $amount = new ImpactAmount($old?->amount ?? BigDecimal::zero(), $new?->amount ?? BigDecimal::zero());
            $name = $charge->component;
            $oldName = $old?->component;
            $newName = $new?->component;
            if ($oldName !== null && $newName !== null && $oldName !== $newName) {
                $name = $oldName . ' → ' . $newName;
            }
            $lines[] = new ImpactLine($name, $charge->band, $amount, tariff: $code);
        }
        return $lines;
    }
}
