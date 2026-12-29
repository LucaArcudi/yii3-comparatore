<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\Catalog\CatalogXmlReader;
use App\Energy\Tariff\TariffRates;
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
     * @param array<string, OfferDiscount> $discounts
     * @param array<string, array{string, string}> $exclusions Motivo e nome della voce esclusa.
     */
    private function __construct(
        public OfferDescriptions $descriptions,
        public string $code,
        public string $type,
        public ?OfferIndex $index,
        public array $components,
        public array $exclusions,
        public array $discounts = [],
        public OfferLimits $limits = new OfferLimits(),
        public OfferCharges $charges = new OfferCharges(),
    ) {}

    public static function fromVersion(string $xml, ?TariffRates $tariffs = null): self
    {
        $offer = new SimpleXMLElement($xml, LIBXML_NONET, false, CatalogXmlReader::XML_NAMESPACE);
        return self::fromOffer($offer, $tariffs);
    }

    public static function fromOffer(SimpleXMLElement $offer, ?TariffRates $tariffs = null): self
    {
        $descriptions = new OfferDescriptions($offer);
        $code = trim((string) $offer->IdentificativiOfferta?->COD_OFFERTA);
        $type = trim((string) $offer->DettaglioOfferta?->TIPO_OFFERTA);
        $index = null;
        if ($type === '02') {
            $index = OfferIndex::fromOffer($offer);
            if ($index === null) {
                return new self($descriptions, $code, $type, null, [], ['index_invalid' => ['index_invalid', '']]);
            }
        } elseif ($type !== '01' || isset($offer->RiferimentiPrezzoEnergia)) {
            return new self($descriptions, $code, $type, null, [], ['variable' => ['variable', '']]);
        }

        $components = OfferComponent::fromOffer($offer);
        if ($components === []) {
            return new self($descriptions, $code, $type, $index, [], ['invalid' => ['invalid', '']]);
        }
        $exclusions = [];
        foreach ($components as $key => $component) {
            if ($component->exclusion !== null) {
                $exclusions[$key] = [$component->exclusion, $component->name];
                unset($components[$key]);
            }
        }
        if ($index !== null && !array_filter($components, static fn(OfferComponent $c): bool => $c->canPriceEnergy())) {
            $exclusions['spread'] = ['spread', ''];
            return new self($descriptions, $code, $type, $index, [], $exclusions);
        }
        $discounts = [];
        /** @var SimpleXMLElement $node */
        foreach ($offer->Sconto ?? [] as $node) {
            $name = trim((string) $node->NOME);
            $key = 'discount:' . $name;
            $discount = OfferDiscount::fromNode($node);
            if ($discount === null || isset($discounts[$key]) || isset($exclusions[$key])) {
                unset($discounts[$key]);
                $exclusions[$key] = ['discount', $name];
                continue;
            }
            $discounts[$key] = $discount;
        }
        $charges = OfferCharges::fromOffer($offer, $tariffs);
        return new self($descriptions, $code, $type, $index, $components, $exclusions + $charges->exclusions, $discounts, OfferLimits::fromOffer($offer), $charges);
    }

    public function options(): SimulationOptions
    {
        return SimulationOptions::fromTerms($this->components, $this->discounts, [$this->limits], [$this->charges]);
    }

    public function canCalculate(): bool
    {
        if ($this->index !== null && !$this->index->allowsManualPrice()) {
            return false;
        }
        // Il solo canone può essere confrontato, ma non rappresenta il costo dell'energia.
        foreach ($this->components as $component) {
            if ($component->canPriceEnergy()) {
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

        $lines = OfferComponent::costs($this->components, $profile, $indexPrice);
        if ($lines === []) {
            throw new LogicException('Nessuna voce di costo disponibile.');
        }
        foreach ($this->charges->costs($profile) as $charge) {
            $lines[] = $charge;
        }
        foreach ($this->discounts as $discount) {
            $line = $discount->cost($profile);
            if ($line !== null) {
                $lines[] = $line;
            }
        }
        return new OfferEstimate($lines, $indexPrice);
    }
}
