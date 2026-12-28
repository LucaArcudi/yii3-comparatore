<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\OfferIndex;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use LogicException;
use SimpleXMLElement;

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
        $old = new SimpleXMLElement($before, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        $new = new SimpleXMLElement($after, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        $code = trim((string) $old->IdentificativiOfferta?->COD_OFFERTA);
        if ($code === '' || $code !== trim((string) $new->IdentificativiOfferta?->COD_OFFERTA)) {
            return new self([], [['code', '']]);
        }
        $beforeType = trim((string) $old->DettaglioOfferta?->TIPO_OFFERTA);
        $afterType = trim((string) $new->DettaglioOfferta?->TIPO_OFFERTA);
        $index = null;
        if ($beforeType === '02' && $afterType === '02') {
            $index = OfferIndex::fromOffer($old);
            $nextIndex = OfferIndex::fromOffer($new);
            if ($index === null || $nextIndex === null) {
                return new self([], [['index_invalid', '']]);
            }
            $reason = $index->incompatibility($nextIndex);
            if ($reason !== null) {
                return new self([], [[$reason, '']]);
            }
        } elseif ($beforeType !== '01' || $afterType !== '01'
            || isset($old->RiferimentiPrezzoEnergia) || isset($new->RiferimentiPrezzoEnergia)) {
            return new self([], [['variable', '']]);
        }

        $left = OfferComponent::fromOffer($old);
        $right = OfferComponent::fromOffer($new);
        if ($index !== null) {
            $reason = self::spreadExclusion($left, $right);
            if ($reason !== null) {
                return new self([], [[$reason, '']]);
            }
        }

        return self::matchComponents($left, $right, $index, self::otherExclusions($old, $new, $comparison));
    }

    /**
     * @param array<string, OfferComponent> $left
     * @param array<string, OfferComponent> $right
     * @param list<array{string, string}> $otherExclusions
     */
    private static function matchComponents(array $left, array $right, ?OfferIndex $index, array $otherExclusions): self
    {
        $pairs = $exclusions = [];
        foreach ($left + $right as $key => $component) {
            $a = $left[$key] ?? null;
            $b = $right[$key] ?? null;
            $reason = $a?->exclusion ?? $b?->exclusion;
            if ($a === null || $b === null) {
                $exclusions[] = ['unmatched', $component->name];
            } elseif ($reason !== null) {
                $exclusions[] = [$reason, $component->name];
            } elseif (array_keys($a->rates) !== array_keys($b->rates)) {
                $exclusions[] = ['incompatible', $component->name];
            } elseif ($index !== null && !$a->isSpread && !$a->isAnnual()) {
                $exclusions[] = ['other_charge', $component->name];
            } else {
                $pairs[] = [$a, $b];
            }
        }

        return new self($pairs, [...$exclusions, ...$otherExclusions], $index);
    }

    /** @return list<array{string, string}> */
    private static function otherExclusions(SimpleXMLElement $old, SimpleXMLElement $new, InspectionResult $comparison): array
    {
        $exclusions = [];
        if (isset($old->Sconto) || isset($new->Sconto)) {
            $exclusions[] = ['discount', ''];
        }
        if (isset($old->ComponentiRegolate->CODICE) || isset($new->ComponentiRegolate->CODICE)) {
            $exclusions[] = ['regulated', ''];
        }
        foreach ($comparison->paths() as $path) {
            if ($path === 'Dispacciamento' || str_starts_with($path, 'Dispacciamento/')) {
                $exclusions[] = ['dispatch', ''];
                break;
            }
        }

        return $exclusions;
    }

    /**
     * Un canone confrontabile da solo non basta se lo spread è ambiguo.
     * @param array<string, OfferComponent> $left
     * @param array<string, OfferComponent> $right
     */
    private static function spreadExclusion(array $left, array $right): ?string
    {
        $isSpread = static fn(OfferComponent $component): bool => $component->isSpread;
        $before = array_filter($left, $isSpread);
        $after = array_filter($right, $isSpread);
        if (count($before) !== 1 || array_keys($before) !== array_keys($after)) {
            return 'spread';
        }

        $key = array_key_first($before);
        $a = $before[$key];
        $b = $after[$key];
        if ($a->exclusion !== null || $b->exclusion !== null) {
            return $a->exclusion ?? $b->exclusion;
        }
        if ($a->isAnnual() || $b->isAnnual() || array_keys($a->rates) !== array_keys($b->rates)) {
            return 'spread';
        }

        return null;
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
            $before = $old->annualCosts($profile);
            $after = $new->annualCosts($profile);
            foreach ($before as $band => $cost) {
                if ($indexPrice !== null && $old->isSpread) {
                    $indexCost = $indexPrice->multipliedBy($profile->kwh($band));
                    if ($indexCost instanceof BigRational) {
                        // 12 decimali del prezzo e 3 del consumo, come per lo spread.
                        $indexCost = $indexCost->toScale(15, RoundingMode::HalfUp);
                    }
                    $lines[] = new ImpactLine(null, $band, new ImpactAmount($indexCost, $indexCost));
                }
                $lines[] = new ImpactLine($old->name, $band, new ImpactAmount($cost, $after[$band]));
            }
        }

        return new ImpactResult($lines, $indexPrice);
    }
}
