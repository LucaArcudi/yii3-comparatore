<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\MarketPrice\MarketPricePresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Yiisoft\Html\Html;

final class SimulationPresenter
{
    public static function descriptions(OfferDescriptions $source, string $prefix = ''): string
    {
        $body = '';
        foreach ($source->indices as [$code, $other]) {
            $body .= Html::div($prefix . self::indexName($code), ['class' => 'fw-semibold text-break']);
            if ($other !== '') {
                $body .= Html::div($other, ['class' => 'text-break mb-2']);
            }
        }
        $terms = '';
        foreach ($source->components as [$name, $text]) {
            $terms .= Html::tag('dt', $name) . Html::tag('dd', $text);
        }
        foreach ($source->discounts as [$name, $text, $condition]) {
            $terms .= Html::tag('dt', Translate::t('Sconto') . ' · ' . $name);
            $terms .= Html::tag('dd', implode(' · ', array_unique(array_filter([$text, $condition], 'strlen'))));
        }
        if ($terms !== '') {
            $body .= Html::tag(
                'details',
                Html::tag('summary', $prefix . Translate::t('Descrizioni del venditore'))
                . Html::tag('dl', $terms, ['class' => 'mt-2 mb-0'])->encode(false),
                ['class' => 'text-break mb-3'],
            )->encode(false);
        }
        return $body;
    }

    public static function badge(bool $canCalculate, bool $partial, bool $differenceOnly = false, bool $pending = false): string
    {
        return match (true) {
            !$canCalculate => Badge::render(Translate::t('Non calcolabile'), 'secondary'),
            $pending => Badge::render(Translate::t('Da verificare'), 'warning'),
            $partial => Badge::render(Translate::t('Parzialmente calcolabile'), 'warning'),
            $differenceOnly => Badge::render(Translate::t('Differenza calcolabile'), 'info'),
            default => Badge::render(Translate::t('Calcolabile'), 'success'),
        };
    }

    /** @return array<int,string> */
    public static function decisionChoices(bool $discount): array
    {
        if ($discount) {
            return [1 => Translate::t('Sottrai in aggiunta'), 0 => Translate::t('Già incluso o non cumulabile')];
        }
        return [1 => Translate::t('Includi'), 0 => Translate::t('Escludi')];
    }

    /**
     * @param list<string> $editions
     * @return array<string,string>
     */
    public static function decisionLabels(
        SimulationOptions $options,
        ?ConsumptionProfile $profile,
        bool $current = false,
        array $editions = [],
    ): array {
        $labels = [];
        foreach ($options->chargesToCheck as $key => $charges) {
            $names = array_unique(array_column($charges, 'name'));
            $prices = [];
            foreach ($charges as $charge) {
                $prices[] = self::chargePrice($charge, $profile);
            }
            $type = match (true) {
                $charges[0]->isEnergy() => Translate::t('Voce a consumo') . ' · ',
                isset($charges[0]->rates[OfferComponent::POWER]) => Translate::t('Quota potenza') . ' · ',
                default => '',
            };
            $labels[$key] = $type . implode(' → ', $names) . ' · ' . implode(' → ', $prices);
        }
        if (!$current) {
            foreach ($options->discountsToCheck as $key => $versions) {
                $position = array_key_first($versions);
                $discount = $versions[$position];
                $label = count($versions) === 1 && isset($editions[$position]) ? $editions[$position] . ' · ' : '';
                $label .= Translate::t('Sconto') . ' · ' . $discount->name . ' · ' . self::rate($discount->band, $discount->rate);
                if (str_starts_with($discount->band, 'F')) {
                    $label .= ' · ' . ($discount->band === 'F0' ? Translate::t('Tutte le fasce') : self::band($discount->band));
                }
                $labels[$key] = $label . ' · ' . ($discount->conditionDescription !== ''
                    ? $discount->conditionDescription . ' · ' : '') . Translate::t('Verifica la cumulabilità se hai diritto allo sconto.');
            }
        }
        return $labels;
    }

    private static function chargePrice(OfferComponent $charge, ?ConsumptionProfile $profile): string
    {
        $prices = [];
        foreach ($charge->rates as $band => $rates) {
            if ($profile === null && count($rates) > 1) {
                return Translate::t('Importo in base al profilo');
            }
            $amount = $profile === null ? $rates[0]->price : OfferRate::effective($rates, $profile, $charge->isEnergy());
            $prices[] = (count($charge->rates) > 1 ? self::band($band) . ' ' : '') . self::rate($band, $amount);
        }
        return implode(' · ', $prices);
    }

    /** @return array<string,string> */
    public static function scenarios(OfferScenarios $scenarios): array
    {
        $without = $scenarios->without;
        $with = $scenarios->with;
        return [
            Translate::t('Senza le voci da verificare') => self::money($without->total),
            Translate::t('Con le voci da verificare') => self::money($with->total),
        ];
    }

    /** @return list<string> */
    public static function anomalies(OfferEstimate|OfferScenarios|null $estimate): array
    {
        if ($estimate instanceof OfferScenarios) {
            return array_values(array_unique([...self::anomalies($estimate->without), ...self::anomalies($estimate->with)]));
        }
        return array_map(self::anomaly(...), $estimate?->anomalies ?? []);
    }

    public static function anomaly(PriceAnomaly $issue): string
    {
        $message = match ($issue->reason) {
            'overlap' => Translate::t('Possibile sovrapposizione con {name}. Verifica che le due voci si sommino.', ['name' => $issue->other]),
            'unit' => Translate::t('Unità di misura da verificare per un costo una tantum.'),
            'rate' => Translate::t('Prezzo insolito. Verifica importo e unità di misura.'),
            'negative' => Translate::t('Totale annuo negativo. Verifica prezzi e sconti.'),
            'annual' => Translate::t('Importo annuo elevato per i consumi e la potenza indicati. Verifica le componenti.'),
        };
        $line = $issue->line;
        if ($line === null) {
            return $message;
        }
        $name = $line->component === null ? Translate::t('Indice di riferimento') : self::component(
            $line->component,
            $line->discount,
            false,
            $line->tariff,
        );
        $rate = self::rate($line->band, $issue->price ?? $line->rate);
        return $name . ' · ' . self::band($line->band) . ' · ' . $rate . ' · ' . $message;
    }

    /** @return list<string> */
    public static function exclusions(OfferSimulation $simulation): array
    {
        $messages = [];
        if ($simulation->index !== null && !$simulation->index->allowsManualPrice()) {
            $messages[] = Translate::t('La stima richiede un coefficiente dell’indice pari a 1 o assente.');
        } elseif (!$simulation->canCalculate() && $simulation->components !== []) {
            $messages[] = Translate::t('Manca un prezzo a consumo utilizzabile per stimare la spesa.');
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
            'spread' => Translate::t('Manca una voce a consumo in €/kWh utilizzabile con l’indice.'),
            'price_type' => Translate::t('La componente richiede un tipo di prezzo non supportato.'),
            'index_invalid' => Translate::t('Serve un solo indice di riferimento con dati validi per ciascuna versione.'),
            'duplicate' => Translate::t('Componente o dati del prezzo ripetuti.'),
            'invalid' => Translate::t('Dati del prezzo mancanti o non validi.'),
            'bands' => Translate::t('Fasce mancanti, ripetute o incoerenti.'),
            'unsupported_bands' => Translate::t('Sono supportate le tariffe monorarie, biorarie F1/F23 e triorarie.'),
            'unit' => Translate::t('Unità di misura o quota annua non supportata.'),
            'tier' => Translate::t('Gli scaglioni di consumo sono incompleti o sovrapposti.'),
            'period' => Translate::t('Periodi di prezzo ambigui o prezzo di riserva mancante.'),
            'discount' => Translate::t('Sconto escluso. Verifica condizioni, durata e base di calcolo nella scheda del venditore.'),
            'inclusive' => Translate::t('Offerta onnicomprensiva con struttura incompleta o incompatibile. Verifica canone, consumo incluso e corrispettivi.'),
            'losses' => Translate::t('Fattore di perdita di rete non disponibile per questa edizione. Il PUN è mostrato senza perdite.'),
            'regulated' => Translate::t('Parametro non disponibile per questa edizione.'),
            'tariff_invalid' => Translate::t('Codice, importo o tipologia cliente non validi o ripetuti.'),
            'tariff_conflict' => Translate::t('Corrispettivi di dispacciamento sovrapposti.'),
            'tariff_quarter' => Translate::t('I prezzi di capacità sono cambiati nel trimestre. Verifica la decorrenza del parametro integrato da una fonte esterna.'),
            'tariff_date' => Translate::t('Codice di dispacciamento fuori dal periodo di validità.'),
        };
        if ($reason === 'regulated' || str_starts_with($reason, 'tariff_')) {
            $component = self::tariff($component);
        }

        return $component === '' ? $message : $component . ' · ' . $message;
    }

    /** @return array<string, string> */
    public static function summary(OfferEstimate $estimate): array
    {
        $values = [
            Translate::t('Spesa annua stimata') => self::money($estimate->total),
            Translate::t('Spesa media mensile') => self::money($estimate->monthlyAverage()),
        ];
        if ($estimate->bill !== null) {
            $values += self::billSummary($estimate->bill);
        }
        if ($estimate->oneOffCharges !== null || $estimate->discounts !== null || $estimate->bill?->afterVat !== null) {
            $values[Translate::t('Prima di sconti e costi una tantum')] = self::money($estimate->beforeDiscountsAndOneOffs());
        }
        if ($estimate->bill !== null) {
            return $values;
        }
        $details = [
            Translate::t('Voci a consumo annue') => $estimate->energy,
            Translate::t('Quote fisse annue') => $estimate->annualCharges,
            Translate::t('Quota potenza annua') => $estimate->powerCharges,
            Translate::t('Costi una tantum') => $estimate->oneOffCharges,
            Translate::t('Sconti del primo anno') => $estimate->discounts,
        ];
        if (count(array_filter($details)) > 1) {
            foreach ($details as $label => $amount) {
                if ($amount !== null) {
                    $values[$label] = self::money($amount);
                }
            }
        }
        return $values;
    }

    /** @return array<string,string> */
    public static function billSummary(DomesticBill $bill): array
    {
        $values = [];
        if ($bill->network !== null && $bill->system !== null) {
            $values[Translate::t('Vendita e dispacciamento')] = self::money($bill->sales);
            $values[Translate::t('Trasporto e gestione contatore')] = self::money($bill->network);
            $values[Translate::t('Oneri di sistema')] = self::money($bill->system);
        } else {
            $values[Translate::t('Vendita, rete e oneri inclusi')] = self::money($bill->sales);
        }
        $values[Translate::t('Accisa')] = self::money($bill->excise);
        $values[Translate::t('IVA')] = self::money($bill->vat);
        if ($bill->afterVat !== null) {
            $values[Translate::t('Sconti dopo IVA')] = self::money($bill->afterVat);
        }
        return $values;
    }

    public static function scope(bool $bill): string
    {
        return $bill
            ? Translate::t('Stima domestica comprensiva di rete, oneri di sistema, accisa e IVA. Esclusi bonus sociale, canone TV, volture e conguagli.')
                . ' ' . Translate::t('Il Portale può pubblicare le tariffe prima della loro decorrenza.')
            : Translate::t('Stima parziale delle voci disponibili. Rete, oneri di sistema, imposte e sconti dopo IVA non sono calcolati separatamente.');
    }

    public static function billWarning(SimulationOptions $options, ConsumptionProfile $profile): string
    {
        if ($profile->power === null || $profile->resident === null) {
            return Translate::t('Indica residenza e potenza impegnata per includere rete, oneri di sistema e imposte.');
        }
        return $options->canEstimateBill($profile)
            ? Translate::t('Parametri domestici incompleti per questa edizione. Il totale della bolletta non è disponibile.')
            : Translate::t('Verifica le voci a consumo prima di stimare la bolletta domestica.');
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
        $heading .= ' · ' . self::consumption($profile->kwh());
        if ($profile->power !== null) {
            $heading .= ' · ' . self::power($profile->power);
        }
        if ($profile->resident !== null) {
            $heading .= ' · ' . ($profile->resident ? Translate::t('Residente') : Translate::t('Non residente'));
        }
        if ($profile->startMonth !== null) {
            $heading .= ' · ' . Translate::t('Attivazione') . ' ' . MarketPricePresenter::month($profile->startMonth);
        }
        return $heading;
    }

    public static function band(string $band): string
    {
        return match ($band) {
            OfferComponent::POWER => Translate::t('Potenza'),
            OfferComponent::ONCE => Translate::t('Una tantum'),
            OfferComponent::ANNUAL => Translate::t('Quota annua'),
            'F0' => Translate::t('Monoraria'),
            'F23' => 'F2 + F3',
            default => $band,
        };
    }

    public static function indexName(string $code): string
    {
        $label = match ($code) {
            '01' => Translate::t('PUN Index GME trimestrale'),
            '08' => Translate::t('PUN Index GME bimestrale'),
            '12' => Translate::t('PUN Index GME mensile'),
            '05' => 'PE',
            default => Translate::t('Indice di riferimento'),
        };
        return $label . ' (' . $code . ')';
    }

    /** @return array<string, string> */
    public static function conditions(SimulationOptions $options): array
    {
        $labels = [
            'email' => Translate::t('Fatturazione elettronica'),
            'online' => Translate::t('Gestione online'),
            'debit' => Translate::t('Domiciliazione bancaria (richiede anche fatturazione elettronica)'),
            'green' => Translate::t('Energia verde opzionale'),
        ];
        foreach ($options->optionalCharges as $key => $name) {
            $type = match (true) {
                in_array($key, $options->energyChoices, true) => Translate::t('Voce a consumo'),
                in_array($key, $options->powerChoices, true) => Translate::t('Quota potenza'),
                default => Translate::t('Opzione'),
            };
            $labels[$key] ??= $type . ' · ' . $name;
        }
        $number = 0;
        foreach ($options->confirmations as $key => $discount) {
            $labels[$key] = Translate::t('Sconto') . ' ' . ++$number . ' · ' . $discount->name;
        }
        return array_intersect_key($labels, array_flip($options->conditions));
    }

    /**
     * @param list<string> $editions
     * @return list<string>
     */
    public static function profileWarnings(SimulationInput $input, ConsumptionProfile $profile, array $editions): array
    {
        $warnings = [];
        foreach ($input->options->limits as $i => $limits) {
            $prefix = isset($editions[$i]) ? $editions[$i] . ' · ' : '';
            if ($profile->resident !== null && !$limits->allowsResidence($profile->resident)) {
                $warnings[] = $prefix . Translate::t('La residenza indicata non rientra tra quelle ammesse dall’offerta.');
            }
            foreach ($limits->violations($profile) as $type => $value) {
                $warnings[] = $prefix . match ($type) {
                    'power_min' => Translate::t('Potenza sotto il minimo di {value}.', ['value' => self::power($value)]),
                    'power_max' => Translate::t('Potenza sopra il massimo di {value}.', ['value' => self::power($value)]),
                    'consumption_min' => Translate::t('Consumo annuo sotto il minimo di {value}.', ['value' => self::consumption($value)]),
                    'consumption_max' => Translate::t('Consumo annuo sopra il massimo di {value}.', ['value' => self::consumption($value)]),
                };
            }
        }
        return $warnings;
    }

    public static function quantity(ConsumptionProfile $profile, string $band): string
    {
        return match ($band) {
            OfferComponent::ANNUAL, OfferComponent::ONCE => '–',
            OfferComponent::POWER => $profile->power === null ? '–' : self::power($profile->power),
            default => self::consumption($profile->kwh($band)),
        };
    }

    public static function unitPrice(OfferCostLine $line): string
    {
        return self::rate($line->band, $line->rate);
    }

    private static function rate(string $band, BigDecimal|BigRational $value): string
    {
        $rate = $value->toScale(12, RoundingMode::HalfUp)->strippedOfTrailingZeros();
        return match ($band) {
            OfferComponent::ANNUAL => self::number($rate, minimum: 2) . ' ' . Translate::t('€/anno'),
            OfferComponent::POWER => self::number($rate, minimum: 2) . ' ' . Translate::t('€/kW/anno'),
            OfferComponent::ONCE => self::number($rate, minimum: 2) . ' €',
            default => self::indexPrice($rate),
        };
    }

    public static function component(string $name, bool $discount, bool $weighted, ?string $tariff = null): string
    {
        if ($tariff !== null) {
            return self::tariff($tariff) . ($name === '' ? '' : ' · ' . $name);
        }
        $label = $discount ? Translate::t('Sconto') . ' · ' . $name : $name;
        return $weighted ? $label . ' · ' . Translate::t('Prezzo medio applicato') : $label;
    }

    public static function tariff(string $code): string
    {
        $name = match ($code) {
            'D01' => Translate::t('Dispacciamento TIDE'),
            'D02' => Translate::t('Dispacciamento maggior tutela (PD)'),
            'D03' => 'MSD',
            'D04' => Translate::t('Modulazione eolica'),
            'D05' => Translate::t('Unità essenziali'),
            'D06' => Translate::t('Funzionamento Terna'),
            'D07' => Translate::t('Capacità produttiva'),
            'D08' => Translate::t('Interrompibilità'),
            'D09' => Translate::t('Mercato della capacità · Tutele graduali'),
            'D10' => Translate::t('Mercato della capacità · Maggior tutela'),
            'D11' => Translate::t('Reintegrazione salvaguardia'),
            'D12' => Translate::t('Reintegrazione tutele graduali'),
            'D13' => 'DispBT',
            'D14' => 'CdispD',
            'D15' => 'Cdisp',
            'D99' => Translate::t('Dispacciamento del venditore'),
            'R01' => Translate::t('Commercializzazione (PCV)'),
            'R02' => Translate::t('Perequazione (PPE)'),
            default => Translate::t('Codice sconosciuto'),
        };
        return $name . ' (' . $code . ')';
    }

    /** @param list<string> $allowed
     * @return array<string,string>
     */
    public static function tariffChoices(array $allowed): array
    {
        $labels = [];
        foreach ($allowed as $value) {
            $labels[$value] = match ($value) {
                'extra' => Translate::t('Si aggiunge alle altre voci'),
                'total' => Translate::t('Copre tutto il dispacciamento a consumo'),
                'ordinary' => Translate::t('Ordinario'),
                'vulnerable' => Translate::t('Vulnerabile'),
                default => self::tariff($value),
            };
        }
        return $labels;
    }

    private static function power(BigDecimal $value): string
    {
        return self::number($value->strippedOfTrailingZeros()) . ' kW';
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

    public static function punLosses(BigDecimal $lossRate): string
    {
        return Translate::t('Per le perdite di rete la stima aggiunge il {percent}% solo al PUN, prima dello spread.', [
            'percent' => self::number($lossRate->multipliedBy(100)->strippedOfTrailingZeros()),
        ]);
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
