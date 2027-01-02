<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\MarketPrice\PunHistory;
use App\Energy\Municipality\MunicipalityEntity;
use App\Energy\Offer\SimulationInput;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Yiisoft\Validator\ValidatorInterface;

/** Cambio fornitore domestico. Il browser non sceglie versione, PUN o sconti. */
final class PublicComparisonInput
{
    private const BILL_FIELDS = ['billMode', 'billRate', 'billMonthly', 'billDispatch'];

    public readonly ComparatorInput $comparison;
    public string $municipality = '';
    public string $annual = '';
    public string $code = '';
    public string $currentPriceType = '';
    public bool $estimatedBands = false;
    private bool $invalid = false;

    public function __construct(ValidatorInterface $validator, PunHistory $history)
    {
        $this->comparison = new ComparatorInput($validator, $history, canViewOffers: false);
    }

    public function fill(array $data): void
    {
        $this->invalid = false;
        $values = [];
        foreach (['municipality', 'annual', 'code', 'currentPriceType', 'residence', 'power', ...SimulationInput::FIELDS, ...self::BILL_FIELDS] as $key) {
            $value = $data[$key] ?? '';
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 180) {
                $this->invalid = true;
                $value = '';
            }
            $values[$key] = trim($value);
        }
        $this->municipality = $values['municipality'];
        $this->annual = $values['annual'];
        $this->code = $values['code'];
        $this->currentPriceType = $values['currentPriceType'];
        $mode = $values['billMode'];
        if ($mode !== '' && !in_array($mode, ['mono', 'pun'], true)
            || $mode === 'mono' && $this->currentPriceType !== '01'
            || $mode === 'pun' && $this->currentPriceType !== '02') {
            $this->invalid = true;
        }
        $this->comparison->current->fill([
            'contract' => $mode === '' ? 'none' : $mode,
            'rate' => $values['billRate'],
            'monthly' => $values['billMonthly'],
            'dispatch' => $values['billDispatch'],
        ]);
        $this->comparison->residence = $values['residence'];
        $simulation = $this->comparison->simulation;
        $simulation->power = $values['power'];
        $simulation->f1 = $values['f1'];
        $simulation->f2 = $values['f2'];
        $simulation->f3 = $values['f3'];
        $this->estimatedBands = $simulation->f1 === '' && $simulation->f2 === '' && $simulation->f3 === '';
    }

    /** @return array<string,list<string>> */
    public function errors(?MunicipalityEntity $town): array
    {
        if ($this->invalid || mb_strlen($this->code) > 64 || !in_array($this->currentPriceType, ['', '01', '02'], true)) {
            return ['' => [Translate::t('Completa i campi evidenziati e controlla i valori inseriti.')]];
        }
        if ($town === null) {
            return ['municipality' => [Translate::t('Comune non riconosciuto o ambiguo. Inserisci il comune di fornitura con la provincia tra parentesi, oppure il codice ISTAT a sei cifre. Se leggi una frazione, indica il comune.')]];
        }
        if (!preg_match('/^' . SimulationInput::POWER_PATTERN . '$/D', $this->annual)) {
            return ['annual' => [Translate::t('Indica il consumo totale degli ultimi 12 mesi in kWh, maggiore di zero.')]];
        }
        $this->comparison->municipality = $town->label();
        $annual = BigDecimal::of(str_replace(',', '.', $this->annual));
        if ($this->estimatedBands) {
            // Portale Offerte v4.4, §3. La terza fascia assorbe l'arrotondamento al Wh.
            $simulation = $this->comparison->simulation;
            $first = $annual->multipliedBy('0.33')->toScale(3, RoundingMode::HalfUp);
            $second = $annual->multipliedBy('0.31')->toScale(3, RoundingMode::HalfUp);
            $simulation->f1 = (string) $first;
            $simulation->f2 = (string) $second;
            $simulation->f3 = (string) $annual->minus($first)->minus($second);
        }
        $errors = $this->comparison->errors($town, []);
        if ($this->usesBillPrices()) {
            // Senza storico PUN rimane disponibile la classifica delle offerte a prezzo fisso.
            if ($this->comparison->current->contract === 'pun' && $this->comparison->simulation->indexMode === 'difference') {
                unset($errors['indexMode']);
            }
            foreach (['rate' => 'billRate', 'monthly' => 'billMonthly', 'dispatch' => 'billDispatch'] as $name => $field) {
                if (isset($errors[$name])) {
                    $errors[$field] = $errors[$name];
                    unset($errors[$name]);
                }
            }
        }
        if ($errors === [] && !$annual->isEqualTo($this->comparison->profile()->kwh())) {
            $errors['annual'][] = Translate::t('La somma di F1, F2 e F3 non coincide con il totale annuo.');
        }

        return $errors;
    }

    public function usesBillPrices(): bool
    {
        return $this->comparison->current->contract !== 'none';
    }

    /** @param array<int,array> $versions */
    public function matchingContract(array $versions): ?array
    {
        $matchId = null;
        foreach ($versions as $id => $version) {
            if ($version['code'] !== $this->code || $version['customer_type'] !== '01'
                || ($this->currentPriceType !== '' && $version['offer_type'] !== $this->currentPriceType)) {
                continue;
            }
            // Un rientro con lo stesso XML non cambia il contratto. Una nuova versione può aver cambiato i prezzi.
            if ($matchId === null) {
                $matchId = $id;
                continue;
            }
            $match = $versions[$matchId];
            if (!isset($match['seller_vat'], $match['content_hash'])
                || ($version['seller_vat'] ?? null) !== $match['seller_vat']
                || ($version['content_hash'] ?? null) !== $match['content_hash']) {
                return null;
            }
        }

        return $matchId === null ? null : $versions[$matchId];
    }
}
