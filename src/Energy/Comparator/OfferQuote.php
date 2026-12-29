<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferDescriptions;
use App\Energy\Offer\OfferEstimate;
use App\Energy\Offer\OfferSimulation;
use App\Energy\Offer\SimulationOptions;
use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/** Le opzioni di un venditore non si applicano mai in blocco a tutto il catalogo. */
final readonly class OfferQuote
{
    /** @param list<string> $reasons */
    private function __construct(
        public ?OfferEstimate $estimate,
        public OfferDescriptions $descriptions,
        public SimulationOptions $options,
        public array $reasons,
        public bool $unsupported,
    ) {}

    /** @param array<string,string> $choices */
    public static function calculate(
        OfferSimulation $terms,
        ConsumptionProfile $profile,
        BigDecimal|BigRational|null $pun,
        array $choices,
        bool $current = false,
    ): self {
        $options = $terms->options();
        $reasons = SimulationPresenter::exclusions($terms);
        $unsupported = !$terms->canCalculate();
        if ($terms->index !== null && !$terms->index->allowsPunHistory()) {
            $unsupported = true;
            $reasons[] = Translate::t('Questo indice non può usare il PUN comune.');
        } elseif ($terms->index !== null && $pun === null) {
            $reasons[] = Translate::t('Seleziona un PUN storico o manuale.');
        }
        if ($options->onlyCommercialEnergy) {
            $reasons[] = Translate::t('Le sole voci a consumo sono classificate come commercializzazione.');
        }
        if ($current && $options->periods) {
            $reasons[] = Translate::t('Prezzi o sconti a termine. Inserisci le condizioni attualmente in vigore.');
        }
        $conditions = $current ? [] : $profile->conditions;
        $optional = $options->optionalCharges + ($current ? [] : $options->confirmations);
        foreach ($optional as $key => $_) {
            if (($current || $key !== 'green') && ($choices[$key] ?? '') === '1') {
                $conditions[] = $key;
            }
        }
        // Il verde standard (06) può da solo coprire il consumo. Se il venditore indica anche
        // prezzi energia (04) solo opzionali, la scelta va risolta prima di ordinare i totali.
        if ($options->energyChoices !== [] && !array_intersect($options->energyChoices, $conditions)) {
            $reasons[] = Translate::t('Seleziona almeno una voce a consumo.');
        } elseif ($options->optionalEnergyPrices !== [] && !array_intersect($options->optionalEnergyPrices, $conditions)) {
            $reasons[] = Translate::t('Il prezzo energia (04) è opzionale. Verifica quali voci coprono il consumo prima di confrontare la stima.');
        }
        $tariffs = [];
        foreach ($options->tariffChoices as $field => $allowed) {
            $selected = $choices[$field] ?? '';
            if (!in_array($selected, $allowed, true)) {
                $reasons[] = Translate::t('Verifica i corrispettivi di dispacciamento prima del confronto.');
                break;
            }
            $tariffs[$field] = $selected;
        }

        if ($reasons !== []) {
            return new self(null, $terms->descriptions, $options, $reasons, $unsupported);
        }
        $selectedProfile = new ConsumptionProfile(
            $profile->f1,
            $profile->f2,
            $profile->f3,
            $profile->power,
            $conditions,
            $profile->startMonth,
            $tariffs,
        );
        $estimate = $terms->calculate($selectedProfile, $terms->index === null ? null : $pun);
        return new self($estimate, $terms->descriptions, $options, [], false);
    }
}
