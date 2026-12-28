<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\OfferIndex;
use App\Energy\Offer\OfferSimulation;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use InvalidArgumentException;
use LogicException;

final readonly class ImpactSimulation
{
    /**
     * @param list<array{OfferComponent, OfferComponent}> $pairs
     * @param list<array{string, string}> $exclusions Motivo e nome della voce esclusa.
     */
    private function __construct(
        private array $pairs,
        public array $exclusions,
        public ?OfferIndex $index = null,
    ) {}

    public static function fromVersions(string $before, string $after, InspectionResult $comparison): self
    {
        $old = OfferSimulation::fromVersion($before);
        $new = OfferSimulation::fromVersion($after);
        if ($old->code === '' || $old->code !== $new->code) {
            return new self([], [['code', '']]);
        }
        if ($old->type !== $new->type) {
            return new self([], [['variable', '']]);
        }

        $exclusions = $old->exclusions + $new->exclusions;
        $unsupported = $exclusions['variable'] ?? $exclusions['index_invalid'] ?? null;
        if ($unsupported !== null) {
            return new self([], [$unsupported]);
        }
        if ($old->index !== null && $new->index !== null) {
            $reason = $old->index->incompatibility($new->index);
            if ($reason !== null) {
                return new self([], [[$reason, '']]);
            }
        }
        if (isset($exclusions['spread'])) {
            return new self([], [$exclusions['spread']]);
        }

        foreach ($comparison->paths() as $path) {
            if ($path === 'Dispacciamento' || str_starts_with($path, 'Dispacciamento/')) {
                $exclusions['dispatch'] = ['dispatch', ''];
                break;
            }
        }

        $pairs = [];
        foreach ($old->components + $new->components as $key => $component) {
            $a = $old->components[$key] ?? null;
            $b = $new->components[$key] ?? null;
            if ($a !== null && $b !== null && array_keys($a->rates) === array_keys($b->rates)) {
                $pairs[] = [$a, $b];
                continue;
            }
            if ($old->index !== null && $component->isSpread) {
                return new self([], [['spread', '']]);
            }
            $reason = $a === null || $b === null ? 'unmatched' : 'incompatible';
            $exclusions[$key] ??= [$reason, $component->name];
        }

        return new self($pairs, array_values($exclusions), $old->index);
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
        foreach ($this->pairs as [$old, $new]) {
            $before = $old->annualCosts($profile, $indexPrice);
            $after = $new->annualCosts($profile, $indexPrice);
            // Le componenti abbinate hanno le stesse fasce, ordinate da OfferComponent.
            foreach ($before as $position => $line) {
                $amount = new ImpactAmount($line->amount, $after[$position]->amount);
                $lines[] = new ImpactLine($line->component, $line->band, $amount);
            }
        }

        return new ImpactResult($lines, $indexPrice);
    }
}
