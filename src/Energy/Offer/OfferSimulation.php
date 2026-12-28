<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\Catalog\CatalogXmlReader;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use InvalidArgumentException;
use LogicException;
use SimpleXMLElement;

/** Condizioni utilizzabili per il calcolo di una singola versione del catalogo. */
final readonly class OfferSimulation
{
    /**
     * @param array<string, OfferComponent> $components Voci ammesse, per identità XML.
     * @param array<string, array{string, string}> $exclusions Motivo e nome della voce esclusa.
     */
    private function __construct(
        public string $code,
        public string $type,
        public ?OfferIndex $index,
        public array $components,
        public array $exclusions,
    ) {}

    public static function fromVersion(string $xml): self
    {
        $offer = new SimpleXMLElement($xml, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        $code = trim((string) $offer->IdentificativiOfferta?->COD_OFFERTA);
        $type = trim((string) $offer->DettaglioOfferta?->TIPO_OFFERTA);
        $index = null;
        if ($type === '02') {
            $index = OfferIndex::fromOffer($offer);
            if ($index === null) {
                return new self($code, $type, null, [], ['index_invalid' => ['index_invalid', '']]);
            }
        } elseif ($type !== '01' || isset($offer->RiferimentiPrezzoEnergia)) {
            return new self($code, $type, null, [], ['variable' => ['variable', '']]);
        }

        $components = OfferComponent::fromOffer($offer);
        if ($components === []) {
            return new self($code, $type, $index, [], ['invalid' => ['invalid', '']]);
        }
        if ($index !== null) {
            $spreads = array_filter($components, static fn(OfferComponent $item): bool => $item->isSpread);
            $spread = count($spreads) === 1 ? $spreads[array_key_first($spreads)] : null;
            if ($spread === null || $spread->isAnnual() || $spread->exclusion !== null) {
                return new self($code, $type, $index, [], ['spread' => [$spread?->exclusion ?? 'spread', '']]);
            }
        }

        $exclusions = [];
        foreach ($components as $key => $component) {
            $reason = $component->exclusion;
            if ($reason === null && $index !== null && !$component->isSpread && !$component->isAnnual()) {
                $reason = 'other_charge';
            }
            if ($reason !== null) {
                $exclusions[$key] = [$reason, $component->name];
                unset($components[$key]);
            }
        }
        if (isset($offer->Sconto)) {
            $exclusions['discount'] = ['discount', ''];
        }
        if (isset($offer->ComponentiRegolate->CODICE)) {
            $exclusions['regulated'] = ['regulated', ''];
        }
        return new self($code, $type, $index, $components, $exclusions);
    }

    public function canCalculate(): bool
    {
        if ($this->index !== null && !$this->index->allowsManualPrice()) {
            return false;
        }
        // Il solo canone può essere confrontato, ma non rappresenta il costo dell'energia.
        foreach ($this->components as $component) {
            if (!$component->isAnnual()) {
                return true;
            }
        }
        return false;
    }

    public function calculate(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice = null): OfferEstimate
    {
        if (!$this->canCalculate()) {
            throw new LogicException('Nessuna stima disponibile per questa offerta.');
        }
        if ($this->index !== null && $indexPrice === null) {
            throw new InvalidArgumentException('Per stimare la spesa serve una quotazione dell’indice.');
        }
        if ($indexPrice !== null && ($this->index === null || $indexPrice->isNegative())) {
            throw new InvalidArgumentException('Valore dell’indice non ammesso per questa offerta.');
        }

        $lines = [];
        foreach ($this->components as $component) {
            array_push($lines, ...$component->annualCosts($profile, $indexPrice));
        }
        if ($lines === []) {
            throw new LogicException('Nessuna voce di costo disponibile.');
        }
        return new OfferEstimate($lines, $indexPrice);
    }
}
