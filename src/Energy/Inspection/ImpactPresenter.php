<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\SimulationPresenter;
use App\Shared\Helpers\Translate;

final class ImpactPresenter
{
    public static function exclusion(string $reason, string $component): string
    {
        $message = match ($reason) {
            'code' => Translate::t('I codici offerta sono diversi.'),
            'variable' => Translate::t('Le due versioni devono essere entrambe a prezzo fisso o entrambe indicizzate. Le formule miste sono escluse.'),
            'index_changed' => Translate::t('È cambiato l’indice di riferimento o la sua definizione.'),
            'coefficient' => Translate::t('È cambiato il coefficiente applicato all’indice.'),
            'index_bands' => Translate::t('Le regole di applicazione del prezzo indicizzato mancano o sono cambiate.'),
            'spread' => Translate::t('Manca una voce a consumo in €/kWh abbinabile nelle due versioni.'),
            'unmatched' => Translate::t('Componente presente in una sola versione.'),
            'incompatible' => Translate::t('Le fasce o le unità di misura sono cambiate.'),
            default => null,
        };
        if ($message === null) {
            return SimulationPresenter::exclusion($reason, $component);
        }
        return $component === '' ? $message : $component . ' · ' . $message;
    }

    /** @return list<string> */
    public static function anomalies(ImpactResult|ImpactScenarios|null $impact, string $from, string $to): array
    {
        if ($impact instanceof ImpactScenarios) {
            return array_values(array_unique([
                ...self::anomalies($impact->without, $from, $to),
                ...self::anomalies($impact->with, $from, $to),
            ]));
        }
        $messages = [];
        foreach ($impact?->previousAnomalies ?? [] as $issue) {
            $messages[] = $from . ' · ' . SimulationPresenter::anomaly($issue);
        }
        foreach ($impact?->currentAnomalies ?? [] as $issue) {
            $messages[] = $to . ' · ' . SimulationPresenter::anomaly($issue);
        }
        return $messages;
    }

    /** @return array<string, string> */
    public static function summary(ImpactResult $impact, string $from, string $to, bool $differenceOnly): array
    {
        $total = $impact->total;
        $differences = [
            Translate::t('Differenza annua') => SimulationPresenter::money($total->difference(), signed: true),
            Translate::t('Differenza media mensile') => SimulationPresenter::money($total->monthlyDifference(), signed: true),
        ];
        if ($differenceOnly) {
            // Senza una quotazione dell’indice la spesa di partenza è sconosciuta.
            $changes = [
                Translate::t('Variazione delle voci a consumo') => $impact->energy,
                Translate::t('Variazione delle quote fisse') => $impact->annualCharges,
                Translate::t('Variazione della quota potenza') => $impact->powerCharges,
                Translate::t('Variazione dei costi una tantum') => $impact->oneOffCharges,
                Translate::t('Effetto degli sconti') => $impact->discounts,
            ];
            foreach ($changes as $label => $amount) {
                if ($amount !== null) {
                    $differences[$label] = SimulationPresenter::money($amount->difference(), signed: true);
                }
            }
            return $differences;
        }

        $values = [
            $from => SimulationPresenter::money($total->before),
            $to => SimulationPresenter::money($total->after),
            ...$differences,
            Translate::t('Variazione sulle voci incluse') => self::percent($total),
        ];
        if ($impact->previousBill !== null && $impact->currentBill !== null) {
            $before = SimulationPresenter::billSummary($impact->previousBill);
            $after = SimulationPresenter::billSummary($impact->currentBill);
            foreach ($before + $after as $label => $_) {
                $values[$label] = ($before[$label] ?? '–') . ' → ' . ($after[$label] ?? '–');
            }
        }
        return $values;
    }

    public static function percent(ImpactAmount $amount): string
    {
        $percentage = $amount->percentage();
        return $percentage === null ? '–' : SimulationPresenter::number($percentage, true, 2) . '%';
    }

    public static function quantity(ImpactAmount $kwh): string
    {
        $before = SimulationPresenter::consumption($kwh->before);
        return $kwh->difference()->isZero() ? $before : $before . ' → ' . SimulationPresenter::consumption($kwh->after);
    }

    /** @return array<string,string> */
    public static function scenarios(ImpactScenarios $scenarios, bool $differenceOnly): array
    {
        $values = [];
        foreach ([
            Translate::t('Senza le voci da verificare') => $scenarios->without->total,
            Translate::t('Con le voci da verificare') => $scenarios->with->total,
        ] as $label => $total) {
            $costs = $differenceOnly ? '' : SimulationPresenter::money($total->before) . ' → ' . SimulationPresenter::money($total->after) . ' · ';
            $values[$label] = $costs . Translate::t('Differenza annua') . ' ' . SimulationPresenter::money($total->difference(), signed: true);
        }
        return $values;
    }
}
