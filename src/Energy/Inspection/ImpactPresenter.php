<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\OfferComponent;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class ImpactPresenter
{
    public static function badge(ImpactSimulation $simulation): string
    {
        return match (true) {
            !$simulation->canCalculate() => Badge::render(Translate::t('Non calcolabile'), 'secondary'),
            $simulation->exclusions !== [] => Badge::render(Translate::t('Parzialmente calcolabile'), 'warning'),
            default => Badge::render(Translate::t('Calcolabile'), 'success'),
        };
    }

    public static function exclusion(string $reason, string $component): string
    {
        $message = match ($reason) {
            'code' => Translate::t('I codici offerta sono diversi.'),
            'variable' => Translate::t('La simulazione richiede due versioni a prezzo fisso senza riferimenti a indici.'),
            'unmatched' => Translate::t('Componente presente in una sola versione.'),
            'duplicate' => Translate::t('Componente o dati del prezzo ripetuti.'),
            'invalid' => Translate::t('Dati del prezzo mancanti o non validi.'),
            'bands' => Translate::t('Fasce mancanti, ripetute o incoerenti.'),
            'unsupported_bands' => Translate::t('Sono supportate le tariffe monorarie, biorarie F1/F23 e triorarie.'),
            'unit' => Translate::t('Unità di misura o quota annua non supportata.'),
            'incompatible' => Translate::t('Le fasce o le unità di misura sono cambiate.'),
            'tier' => Translate::t('Prezzo legato a scaglioni di consumo.'),
            'period' => Translate::t('Prezzo valido solo in determinati periodi.'),
            'discount' => Translate::t('Gli sconti richiedono la verifica delle condizioni di applicazione.'),
            'regulated' => Translate::t('Le componenti regolate richiedono valori esterni.'),
            'dispatch' => Translate::t('La variazione del dispacciamento è esclusa dalla stima.'),
        };

        return $component === '' ? $message : $component . ' · ' . $message;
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

    public static function percent(ImpactAmount $amount): string
    {
        $percentage = $amount->percentage();
        return $percentage === null ? '–' : self::number($percentage, true, 2) . '%';
    }

    public static function consumption(BigDecimal $value): string
    {
        return self::number($value->strippedOfTrailingZeros()) . ' kWh';
    }

    private static function number(BigDecimal $value, bool $signed = false, int $minimum = 0): string
    {
        $it = Translate::locale() === 'it';
        $prefix = $value->isNegative() ? '-' : ($signed && $value->isPositive() ? '+' : '');
        [$whole, $fraction] = array_pad(explode('.', (string) $value->abs(), 2), 2, '');
        $grouped = strrev(implode($it ? '.' : ',', str_split(strrev($whole), 3)));
        $fraction = str_pad($fraction, $minimum, '0');

        return $prefix . $grouped . ($fraction === '' ? '' : ($it ? ',' : '.') . $fraction);
    }
}
