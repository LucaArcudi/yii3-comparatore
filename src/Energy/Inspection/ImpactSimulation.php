<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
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
    ) {}

    public static function fromVersions(string $before, string $after, InspectionResult $comparison): self
    {
        $old = new SimpleXMLElement($before, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        $new = new SimpleXMLElement($after, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        $code = trim((string) $old->IdentificativiOfferta?->COD_OFFERTA);
        if ($code === '' || $code !== trim((string) $new->IdentificativiOfferta?->COD_OFFERTA)) {
            return new self([], [['code', '']]);
        }
        foreach ([$old, $new] as $offer) {
            if (trim((string) $offer->DettaglioOfferta?->TIPO_OFFERTA) !== '01' || isset($offer->RiferimentiPrezzoEnergia)) {
                return new self([], [['variable', '']]);
            }
        }

        $left = OfferComponent::fromOffer($old);
        $right = OfferComponent::fromOffer($new);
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
            } else {
                $pairs[] = [$a, $b];
            }
        }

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

        return new self($pairs, $exclusions);
    }

    public function canCalculate(): bool
    {
        return $this->pairs !== [];
    }

    public function calculate(ConsumptionProfile $profile): ImpactResult
    {
        if (!$this->canCalculate()) {
            throw new LogicException('Nessuna componente confrontabile.');
        }

        $lines = [];
        foreach ($this->pairs as [$old, $new]) {
            $before = $old->annualCosts($profile);
            $after = $new->annualCosts($profile);
            foreach ($before as $band => $cost) {
                $lines[] = new ImpactLine($old->name, $band, new ImpactAmount($cost, $after[$band]));
            }
        }

        return new ImpactResult($lines);
    }
}
