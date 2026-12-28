<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\MarketPrice\MarketPricePresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

final class SimulationPresenter
{
    public static function badge(bool $canCalculate, bool $partial, bool $differenceOnly = false): string
    {
        return match (true) {
            !$canCalculate => Badge::render(Translate::t('Non calcolabile'), 'secondary'),
            $partial => Badge::render(Translate::t('Parzialmente calcolabile'), 'warning'),
            $differenceOnly => Badge::render(Translate::t('Differenza calcolabile'), 'info'),
            default => Badge::render(Translate::t('Calcolabile'), 'success'),
        };
    }

    /** @return list<string> */
    public static function exclusions(OfferSimulation $simulation): array
    {
        $messages = [];
        if ($simulation->index !== null && !$simulation->index->allowsManualPrice()) {
            $messages[] = Translate::t('La stima richiede un coefficiente dell’indice pari a 1 o assente.');
        } elseif (!$simulation->canCalculate() && $simulation->components !== []) {
            $messages[] = Translate::t('Sono disponibili solo quote fisse. Manca un prezzo a consumo utilizzabile per stimare la spesa.');
        }
        foreach ($simulation->exclusions as [$reason, $component]) {
            $messages[] = self::exclusion($reason, $component);
        }
        return $messages;
    }

    public static function exclusion(string $reason, string $component): string
    {
        $message = match ($reason) {
            'variable' => Translate::t('La stima richiede un’offerta a prezzo fisso o indicizzata con regole riconoscibili.'),
            'spread' => Translate::t('Serve un solo spread identificabile in €/kWh.'),
            'price_type' => Translate::t('La componente richiede un tipo di prezzo non supportato.'),
            'index_invalid' => Translate::t('Serve un solo indice di riferimento con dati validi per ciascuna versione.'),
            'other_charge' => Translate::t('Voce diversa dallo spread e dalle quote fisse annue.'),
            'duplicate' => Translate::t('Componente o dati del prezzo ripetuti.'),
            'invalid' => Translate::t('Dati del prezzo mancanti o non validi.'),
            'bands' => Translate::t('Fasce mancanti, ripetute o incoerenti.'),
            'unsupported_bands' => Translate::t('Sono supportate le tariffe monorarie, biorarie F1/F23 e triorarie.'),
            'unit' => Translate::t('Unità di misura o quota annua non supportata.'),
            'tier' => Translate::t('Prezzo legato a scaglioni di consumo.'),
            'period' => Translate::t('Prezzo valido solo in determinati periodi.'),
            'discount' => Translate::t('Gli sconti richiedono la verifica delle condizioni di applicazione.'),
            'regulated' => Translate::t('Le componenti regolate richiedono valori esterni.'),
        };

        return $component === '' ? $message : $component . ' · ' . $message;
    }

    /** @return array<string, string> */
    public static function summary(OfferEstimate $estimate): array
    {
        $values = [
            Translate::t('Spesa annua stimata') => self::money($estimate->total),
            Translate::t('Spesa media mensile') => self::money($estimate->monthlyAverage()),
        ];
        if ($estimate->energy !== null && $estimate->annualCharges !== null) {
            $values[Translate::t('Voci a consumo annue')] = self::money($estimate->energy);
            $values[Translate::t('Quote fisse annue')] = self::money($estimate->annualCharges);
        }
        return $values;
    }

    public static function heading(SimulationInput $input, ConsumptionProfile $profile, BigDecimal|BigRational|null $price, bool $differenceOnly = false): string
    {
        $heading = $differenceOnly ? Translate::t('Impatto a parità di indice') : Translate::t('Stima annua');
        if ($price !== null) {
            if ($input->usesHistory()) {
                $heading .= ' · ' . Translate::t('Portale Offerte') . ' · ' . MarketPricePresenter::period($input->indexFrom, $input->indexTo);
            }
            $label = $input->usesHistory() ? Translate::t('PUN storico') : Translate::t('Indice ipotizzato');
            $heading .= ' · ' . $label . ' ' . self::indexPrice($price);
        }
        return $heading . ' · ' . self::consumption($profile->kwh());
    }

    public static function band(string $band): string
    {
        return match ($band) {
            OfferComponent::ANNUAL => Translate::t('Quota annua'),
            'F0' => Translate::t('Monoraria'),
            'F23' => 'F2 + F3',
            default => $band,
        };
    }

    public static function money(BigDecimal $value, bool $signed = false, bool $detail = false): string
    {
        // Il dettaglio conserva anche le frazioni di centesimo usate per i totali.
        $amount = $detail ? $value->strippedOfTrailingZeros() : $value->toScale(2, RoundingMode::HalfUp);
        return self::number($amount, $signed, $detail ? 3 : 2) . ' €';
    }

    public static function consumption(BigDecimal $value): string
    {
        return self::number($value->strippedOfTrailingZeros()) . ' kWh';
    }

    public static function indexPrice(BigDecimal|BigRational $value): string
    {
        $price = $value->toScale(12, RoundingMode::HalfUp)->strippedOfTrailingZeros();
        return self::number($price, minimum: 3) . ' €/kWh';
    }

    public static function number(BigDecimal $value, bool $signed = false, int $minimum = 0): string
    {
        $it = Translate::locale() === 'it';
        $prefix = $value->isNegative() ? '-' : ($signed && $value->isPositive() ? '+' : '');
        [$whole, $fraction] = array_pad(explode('.', (string) $value->abs(), 2), 2, '');
        $grouped = strrev(implode($it ? '.' : ',', str_split(strrev($whole), 3)));
        $fraction = str_pad($fraction, $minimum, '0');

        return $prefix . $grouped . ($fraction === '' ? '' : ($it ? ',' : '.') . $fraction);
    }
}
