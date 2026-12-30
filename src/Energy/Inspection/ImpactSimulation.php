<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\DomesticBill;
use App\Energy\Offer\FixedFees;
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
     * @param list<FixedFees> $fixedFees Una verifica per edizione.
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
        private array $fixedFees = [],
        private bool $domestic = false,
        private ?TariffRates $domesticRates = null,
        private ?int $previousIncludedKwh = null,
        private ?int $currentIncludedKwh = null,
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
        if (isset($exclusions['inclusive']) || ($old->includedKwh === null) !== ($new->includedKwh === null)) {
            return new self($descriptions, [], [['inclusive', '']]);
        }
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
            // Una quota esclusa dal confronto non deve richiedere una scelta o un mese di attivazione.
            [FixedFees::fromComponents(array_column($pairs, 0)), FixedFees::fromComponents(array_column($pairs, 1))],
            $old->domestic && $new->domestic && $hasEnergy,
            $old->domesticRates,
            $old->includedKwh,
            $new->includedKwh,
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
                $next[$keys[0]] = $next[$newKey]->withPreviousOption($old->components[$keys[0]]);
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
        $feesToCheck = [];
        foreach ($this->fixedFees as $fees) {
            $feesToCheck += $fees->options;
        }
        return SimulationOptions::fromTerms(
            $components,
            $discounts,
            $this->limits,
            [$this->previousCharges, $this->currentCharges],
            $feesToCheck,
            $this->domestic,
            $this->previousIncludedKwh !== null,
        );
    }

    public function canCalculate(): bool
    {
        return $this->pairs !== [];
    }

    public function calculate(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice = null): ImpactResult|ImpactScenarios
    {
        if (!$this->canCalculate()) {
            throw new LogicException('Nessuna componente confrontabile.');
        }
        if ($indexPrice !== null && (!$this->index?->allowsManualPrice() || $indexPrice->isNegative())) {
            throw new InvalidArgumentException('Valore dell’indice non ammesso per questa simulazione.');
        }

        // Una quota standard in un'edizione non risolve l'ambiguità dell'altra.
        $pending = [];
        foreach ($this->fixedFees as $fees) {
            array_push($pending, ...$fees->pending($profile));
        }
        if ($pending !== []) {
            return new ImpactScenarios(
                $this->impact($profile->withFixedFees($pending, false), $indexPrice),
                $this->impact($profile->withFixedFees($pending, true), $indexPrice),
            );
        }
        return $this->impact($profile, $indexPrice);
    }

    private function impact(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice): ImpactResult
    {
        $lines = [];
        $before = OfferComponent::costs(array_column($this->pairs, 0), $profile, $indexPrice, $this->previousIncludedKwh);
        $after = OfferComponent::costs(array_column($this->pairs, 1), $profile, $indexPrice, $this->currentIncludedKwh);
        foreach ($before as $position => $line) {
            $next = $after[$position];
            $amount = new ImpactAmount($line->amount, $next->amount);
            $name = $line->component;
            if ($name !== null && $next->component !== null && $name !== $next->component) {
                $name .= ' → ' . $next->component;
            }
            $quantity = $line->adjustedKwh !== null && $next->adjustedKwh !== null
                ? new ImpactAmount($line->adjustedKwh, $next->adjustedKwh) : null;
            $lines[] = new ImpactLine($name, $line->band, $amount, weighted: $line->weighted || $next->weighted, adjustedKwh: $quantity);
        }

        array_push($lines, ...$this->tariffLines($profile));
        $previousCredit = $currentCredit = null;
        foreach ($this->discounts as [$previous, $current]) {
            $first = $previous?->cost($profile);
            $last = $current?->cost($profile);
            if ($first !== null && $previous?->afterVat) {
                $previousCredit = $first->amount->plus($previousCredit ?? 0);
                $first = null;
            }
            if ($last !== null && $current?->afterVat) {
                $currentCredit = $last->amount->plus($currentCredit ?? 0);
                $last = null;
            }
            $discount = $first ?? $last;
            if ($discount !== null) {
                $amount = new ImpactAmount($first?->amount ?? BigDecimal::zero(), $last?->amount ?? BigDecimal::zero());
                $lines[] = new ImpactLine($discount->component, $discount->band, $amount, discount: true, weighted: $first?->weighted || $last?->weighted);
            }
        }
        $previousBill = $currentBill = null;
        if ($this->domesticRates !== null && $this->exclusions === [] && ($this->index === null || $indexPrice !== null)
            && $this->options()->canEstimateBill($profile)) {
            $sales = ImpactAmount::sum(array_column($lines, 'amount'));
            $inclusive = $this->previousIncludedKwh !== null;
            $previousBill = DomesticBill::calculate($this->domesticRates, $profile, $sales->before, $previousCredit, $inclusive);
            $currentBill = DomesticBill::calculate($this->domesticRates, $profile, $sales->after, $currentCredit, $inclusive);
        }
        return new ImpactResult($lines, $indexPrice, $previousBill, $currentBill);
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
