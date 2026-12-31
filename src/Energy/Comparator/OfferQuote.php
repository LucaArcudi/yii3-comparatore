<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferDescriptions;
use App\Energy\Offer\OfferEstimate;
use App\Energy\Offer\OfferScenarios;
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
        public ?OfferScenarios $scenarios = null,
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
        if ($terms->domestic && ($terms->tariffs?->missingDomestic() !== [] || $profile->power === null || $profile->resident === null)) {
            $reasons[] = Translate::t('Dati insufficienti per la bolletta domestica. Offerta esclusa dalla classifica.');
        }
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
        $decisions = array_intersect_key($choices, $options->chargesToCheck + $options->discountsToCheck);
        if ($profile->power === null && ($options->needsPower() || $options->needsOptionalPower($decisions, $conditions))) {
            $reasons[] = Translate::t('Inserisci la potenza impegnata indicata in bolletta.');
        }
        $hasPrice = $options->hasEnergyPrice($decisions);
        if (!$hasPrice) {
            $reasons[] = $options->energyChoices !== []
                ? Translate::t('Seleziona almeno una voce a consumo.')
                : Translate::t('Il prezzo energia (04) è opzionale. Verifica quali voci coprono il consumo prima di confrontare la stima.');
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

        $selectedProfile = new ConsumptionProfile(
            $profile->f1,
            $profile->f2,
            $profile->f3,
            $profile->power,
            $conditions,
            $profile->startMonth,
            $tariffs,
            $decisions,
            $profile->resident,
        );
        $canPreview = $reasons === [];
        $pending = $terms->review->pending($selectedProfile, $current);
        $charges = array_intersect($pending, array_keys($options->chargesToCheck));
        if ($charges !== [] && ($hasPrice || array_diff($charges, $options->energyChoices) !== [])) {
            $reasons[] = Translate::t('Verifica quali componenti opzionali si applicano al contratto.');
        }
        if (array_intersect($pending, array_keys($options->discountsToCheck)) !== []) {
            $reasons[] = Translate::t('Verifica se lo sconto si aggiunge al prezzo o è già compreso.');
        }
        if (!$canPreview) {
            return new self(null, $terms->descriptions, $options, $reasons, $unsupported);
        }
        $estimate = $terms->calculate($selectedProfile, $terms->index === null ? null : $pun, recurring: $current);
        array_push($reasons, ...SimulationPresenter::anomalies($estimate));
        if ($estimate instanceof OfferScenarios) {
            return new self(null, $terms->descriptions, $options, $reasons, false, $estimate);
        }
        return new self($reasons === [] ? $estimate : null, $terms->descriptions, $options, $reasons, false);
    }
}
