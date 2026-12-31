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
    public PriceReview $review;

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
        public bool $domestic = false,
        public ?TariffRates $tariffs = null,
        public ?int $includedKwh = null,
    ) {
        $this->review = new PriceReview($components, $discounts);
    }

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
        $detail = $offer->DettaglioOfferta;
        $domestic = trim((string) $detail?->TIPO_CLIENTE) === '01' && count($detail?->TIPO_CLIENTE ?? []) === 1;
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
            $discount = OfferDiscount::fromNode($node, $domestic);
            if ($discount === null || isset($discounts[$key]) || isset($exclusions[$key])) {
                unset($discounts[$key]);
                $exclusions[$key] = ['discount', $name];
                continue;
            }
            $discounts[$key] = $discount;
        }
        $charges = OfferCharges::fromOffer($offer, $tariffs);
        if ($index?->allowsPunHistory() && !isset($tariffs->values['lambda'])) {
            $exclusions['losses'] = ['losses', ''];
        }
        $includedKwh = null;
        if ($detail !== null && (isset($detail->OFFERTA_ONNICOMPRENSIVA) || isset($detail->CONSUMO_CANONE))) {
            $includedKwh = self::inclusiveConsumption($detail, $components);
            if (!$domestic || $includedKwh === null || $exclusions !== [] || isset($offer->Dispacciamento)
                || isset($offer->ComponentiRegolate) || ($tariffs !== null && $tariffs->editionDate < '2026-04-01')) {
                return new self($descriptions, $code, $type, $index, [], ['inclusive' => ['inclusive', '']]);
            }
        }
        return new self(
            $descriptions,
            $code,
            $type,
            $index,
            $components,
            $exclusions + $charges->exclusions,
            $discounts,
            OfferLimits::fromOffer($offer),
            $charges,
            $domestic,
            $tariffs,
            $includedKwh,
        );
    }

    /**
     * SII §6, punti 20–21. Zero indica l'offerta onnicomprensiva senza consumo prepagato.
     * @param array<string,OfferComponent> $components
     */
    private static function inclusiveConsumption(SimpleXMLElement $detail, array $components): ?int
    {
        if (count($detail->OFFERTA_ONNICOMPRENSIVA ?? []) !== 1 || count($components) !== 2) {
            return null;
        }
        $expected = ['01' => OfferComponent::ANNUAL, '02' => 'F0'];
        foreach ($components as $component) {
            $band = $expected[$component->area] ?? null;
            if ($band === null || $component->option !== null || array_keys($component->rates) !== [$band]
                || count($component->rates[$band]) !== 1 || $component->rates[$band][0]->period !== null
                || $component->rates[$band][0]->hasTier()) {
                return null;
            }
            unset($expected[$component->area]);
        }
        $code = trim((string) $detail->OFFERTA_ONNICOMPRENSIVA);
        $kwh = trim((string) $detail->CONSUMO_CANONE);
        return match (true) {
            $code === '01' && !isset($detail->CONSUMO_CANONE) => 0,
            $code === '02' && count($detail->CONSUMO_CANONE ?? []) === 1 && preg_match('/^\d{1,9}$/D', $kwh) === 1 => (int) $kwh,
            default => null,
        };
    }

    public function options(): SimulationOptions
    {
        return SimulationOptions::fromTerms(
            $this->components,
            $this->discounts,
            [$this->limits],
            [$this->charges],
            [$this->review],
            $this->domestic,
            $this->includedKwh !== null,
        );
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

    public function calculate(
        ConsumptionProfile $profile,
        BigDecimal|BigRational|null $indexPrice = null,
        bool $recurring = false,
    ): OfferEstimate|OfferScenarios {
        if (!$this->canCalculate()) {
            throw new LogicException('Nessuna stima disponibile per questa offerta.');
        }
        if ($this->index !== null && $indexPrice === null) {
            throw new InvalidArgumentException('Per stimare la spesa serve una quotazione dell’indice.');
        }
        if ($indexPrice !== null && ($this->index === null || $indexPrice->isNegative())) {
            throw new InvalidArgumentException('Valore dell’indice non ammesso per questa offerta.');
        }

        if (!$this->options()->hasEnergyPrice($profile->decisions)) {
            throw new InvalidArgumentException('Seleziona almeno una voce a consumo.');
        }
        $pending = $this->review->pending($profile, $recurring);
        if ($pending !== []) {
            return new OfferScenarios(
                $this->estimate($profile->withDecisions($pending, false), $indexPrice, $recurring),
                $this->estimate($profile->withDecisions($pending, true), $indexPrice, $recurring),
            );
        }
        return $this->estimate($profile, $indexPrice, $recurring);
    }

    private function estimate(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice, bool $recurring): OfferEstimate
    {
        $appliedPrice = $this->index?->appliedPrice($indexPrice, $this->tariffs);
        $lines = OfferComponent::costs($this->components, $profile, $appliedPrice, $this->includedKwh);
        if ($recurring) {
            $lines = array_values(array_filter($lines, static fn(OfferCostLine $line): bool => $line->band !== OfferComponent::ONCE));
        }
        if ($lines === []) {
            throw new LogicException('Nessuna voce di costo disponibile.');
        }
        foreach ($this->charges->costs($profile) as $charge) {
            $lines[] = $charge;
        }
        $afterVat = null;
        $credits = [];
        foreach ($recurring ? [] : $this->discounts as $discount) {
            $line = $this->review->discountCost($discount, $profile);
            if ($line !== null && $discount->afterVat) {
                $credits[] = $line;
                $afterVat = $line->amount->plus($afterVat ?? 0);
            } elseif ($line !== null) {
                $lines[] = $line;
            }
        }
        $bill = null;
        if ($this->domestic && $this->tariffs !== null && $this->exclusions === [] && $this->options()->canEstimateBill($profile)) {
            $bill = DomesticBill::calculate(
                $this->tariffs,
                $profile,
                BigDecimal::sum(...array_column($lines, 'amount')),
                $afterVat,
                $this->includedKwh !== null,
            );
        }
        $anomalies = PriceAnomaly::detect($bill === null ? $lines : [...$lines, ...$credits], $profile, $bill);
        return new OfferEstimate($lines, $indexPrice, $bill, $anomalies);
    }
}
