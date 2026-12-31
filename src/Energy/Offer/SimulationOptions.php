<?php

declare(strict_types=1);

namespace App\Energy\Offer;

/** Dati del profilo che incidono sulle voci effettivamente simulabili. */
final readonly class SimulationOptions
{
    /**
     * @param list<string> $conditions
     * @param list<OfferLimits> $limits Un insieme di limiti per versione.
     * @param array<string, string> $optionalCharges
     * @param array<string, OfferDiscount> $confirmations
     * @param list<string> $energyChoices
     * @param list<string> $optionalEnergyPrices Prezzi 04 quando nessuno di essi è standard.
     * @param list<string> $powerChoices
     * @param array<string,list<string>> $tariffChoices
     * @param list<string> $tariffSupplements
     * @param array<string,non-empty-list<OfferComponent>> $chargesToCheck Quote da verificare, in ordine di edizione.
     * @param array<string,non-empty-array<int,OfferDiscount>> $discountsToCheck Sconti per posizione dell'edizione.
     */
    public function __construct(
        public bool $powerCharge = false,
        public bool $tiers = false,
        public bool $periods = false,
        public bool $needsStartMonth = false,
        public array $conditions = [],
        public array $limits = [],
        public array $optionalCharges = [],
        public array $confirmations = [],
        public array $energyChoices = [],
        public array $powerChoices = [],
        public bool $onlyCommercialEnergy = false,
        public array $tariffChoices = [],
        public ?string $tariffDate = null,
        public array $tariffSupplements = [],
        public array $optionalEnergyPrices = [],
        public array $chargesToCheck = [],
        public array $discountsToCheck = [],
        public bool $domestic = false,
        public bool $inclusive = false,
    ) {}

    /**
     * @param array<OfferComponent> $components
     * @param array<OfferDiscount> $discounts
     * @param list<OfferLimits> $limits
     * @param list<OfferCharges> $tariffs
     * @param list<PriceReview> $reviews
     */
    public static function fromTerms(
        array $components,
        array $discounts,
        array $limits,
        array $tariffs = [],
        array $reviews = [],
        bool $domestic = false,
        bool $inclusive = false,
    ): self {
        $power = $tiers = $periods = $needsStart = $standardEnergy = false;
        $charges = $confirmations = $energyChoices = $powerChoices = [];
        $energyAreas = [];
        $standardPrice = false;
        $optionalPrices = $checked = $chargesToCheck = [];
        /** @var array<string,non-empty-array<int,OfferDiscount>> $discountsToCheck */
        $discountsToCheck = [];
        foreach ($reviews as $position => $review) {
            $checked += $review->charges;
            foreach ($review->discounts as $key => $discount) {
                $discountsToCheck[$key][$position] = $discount;
            }
        }
        foreach ($components as $component) {
            $option = $component->option;
            $hasPower = isset($component->rates[OfferComponent::POWER]);
            if ($component->canPriceEnergy()) {
                $energyAreas[$component->area] = true;
                if ($component->area === '04') {
                    if ($option === null) {
                        $standardPrice = true;
                    } else {
                        $optionalPrices[] = $option;
                    }
                }
            }
            if ($option === null) {
                $power = $power || $hasPower;
                $standardEnergy = $standardEnergy || $component->canPriceEnergy();
            } else {
                if (isset($checked[$option])) {
                    $chargesToCheck[$option][] = $component;
                } else {
                    $charges[$option] = $component->name;
                }
                if ($component->canPriceEnergy()) {
                    $energyChoices[] = $option;
                }
                if ($hasPower) {
                    $powerChoices[] = $option;
                }
            }
            foreach ($component->rates as $rates) {
                foreach ($rates as $rate) {
                    $tiers = $tiers || $rate->hasTier();
                    $periods = $periods || $rate->period !== null;
                    $needsStart = $needsStart || $rate->period?->until !== null;
                }
            }
        }
        $conditions = array_keys($charges);
        foreach ($discounts as $discount) {
            foreach ($discount->conditions as $key) {
                $conditions[] = $key;
                if (str_starts_with($key, 'discount-')) {
                    $confirmations[$key] = $discount;
                }
            }
            $periods = $periods || $discount->period !== null;
            $needsStart = $needsStart || $discount->period?->until !== null;
        }
        $choices = $supplements = [];
        $date = null;
        foreach ($tariffs as $tariff) {
            $choices += $tariff->choices;
            $date ??= $tariff->date;
            array_push($supplements, ...$tariff->supplements);
        }
        return new self(
            $power,
            $tiers,
            $periods,
            $needsStart,
            array_values(array_unique($conditions)),
            $limits,
            $charges,
            $confirmations,
            $standardEnergy ? [] : array_values(array_unique($energyChoices)),
            $powerChoices,
            onlyCommercialEnergy: !$inclusive && array_keys($energyAreas) === ['02'],
            tariffChoices: $choices,
            tariffDate: $date,
            tariffSupplements: array_values(array_unique($supplements)),
            optionalEnergyPrices: $standardPrice ? [] : array_values(array_unique($optionalPrices)),
            chargesToCheck: $chargesToCheck,
            discountsToCheck: $discountsToCheck,
            domestic: $domestic,
            inclusive: $inclusive,
        );
    }

    public function needsPower(): bool
    {
        foreach ($this->limits as $limits) {
            if ($limits->hasPowerLimits()) {
                return true;
            }
        }
        return $this->powerCharge;
    }

    /**
     * Anche l'anteprima con la quota inclusa richiede i kW.
     * @param array<string,string> $decisions
     * @param list<string> $conditions
     */
    public function needsOptionalPower(array $decisions, array $conditions): bool
    {
        foreach ($this->powerChoices as $key) {
            if ((isset($this->chargesToCheck[$key]) && ($decisions[$key] ?? '') !== '0')
                || in_array($key, $conditions, true)) {
                return true;
            }
        }
        return false;
    }

    /** @param array<string,string> $decisions */
    public function hasEnergyPrice(array $decisions): bool
    {
        $required = $this->optionalEnergyPrices ?: $this->energyChoices;
        foreach ($required as $key) {
            if (($decisions[$key] ?? null) === '1') {
                return true;
            }
        }
        return $required === [];
    }

    public function canEstimateBill(ConsumptionProfile $profile): bool
    {
        return $this->domestic && $profile->power !== null && $profile->resident !== null
            && !$this->onlyCommercialEnergy
            && $this->hasEnergyPrice($profile->decisions);
    }
}
