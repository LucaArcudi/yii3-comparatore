<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\MarketPrice\PunHistory;
use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use DateTimeImmutable;
use DateTimeZone;
use Yiisoft\Validator\Result;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\RulesProviderInterface;
use Yiisoft\Validator\ValidatorInterface;

final class SimulationInput implements RulesProviderInterface
{
    public const FIELDS = ['f1', 'f2', 'f3'];
    public const PATTERN = '[0-9]{1,9}([.,][0-9]{1,3})?';
    public const POWER_PATTERN = '(?=.*[1-9])' . self::PATTERN;
    public const INDEX_PATTERN = '[0-9]([.,][0-9]{1,12})?';

    public string $f1 = '4000';
    public string $f2 = '3000';
    public string $f3 = '3000';
    public ?string $power = '';
    public string $residence = '';
    public string $startMonth = '';
    /** @var list<string> */
    public array $conditions = [];
    private bool $invalidConditions = false;
    /** @var array<string,string> */
    public array $decisions = [];
    private bool $invalidDecisions = false;
    /** @var array<string,string> */
    public array $tariffChoices = [];
    private bool $invalidTariffs = false;
    public ?string $indexPrice = '';
    public string $indexMode = 'difference';
    public string $indexFrom = '';
    public string $indexTo = '';
    private ?PunHistory $history = null;

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly bool $requireIndexPrice = false,
        public readonly SimulationOptions $options = new SimulationOptions(),
    ) {
        if (isset($options->tariffChoices['custom'])) {
            $this->tariffChoices['custom'] = 'extra';
        }
        if ($this->options->needsStartMonth) {
            $this->startMonth = (new DateTimeImmutable('now', new DateTimeZone(AppTime::DISPLAY_ZONE)))->format('Y-m');
        }
        if ($requireIndexPrice) {
            $this->indexMode = 'manual';
        }
    }

    public function useHistory(PunHistory $history): void
    {
        $this->history = $history;
        $this->indexTo = $history->latestMonth() ?? '';
        $this->indexFrom = $history->lastYearStart() ?? $this->indexTo;
        if ($this->indexTo !== '') {
            $this->indexMode = $this->indexFrom === $this->indexTo ? 'latest' : 'year';
        }
    }

    public function fill(array $data): self
    {
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            $this->{$field} = is_string($value) ? trim($value) : '';
        }
        $power = array_key_exists('power', $data) ? $data['power'] : '';
        $this->power = is_string($power) ? trim($power) : null;
        if ($this->options->domestic) {
            $residence = $data['residence'] ?? '';
            $this->residence = is_string($residence) ? trim($residence) : 'invalid';
        }
        if ($this->options->needsStartMonth) {
            $startMonth = $data['startMonth'] ?? null;
            $this->startMonth = is_string($startMonth) ? trim($startMonth) : '';
        }
        $selected = $data['conditions'] ?? [];
        // Il campo nascosto del MultiSelect invia una stringa vuota senza opzioni selezionate.
        if ($selected === '') {
            $selected = [];
        }
        $this->conditions = [];
        $this->invalidConditions = !is_array($selected) || !array_is_list($selected);
        if (!$this->invalidConditions) {
            foreach ($selected as $option) {
                if (!is_string($option) || !in_array($option, $this->options->conditions, true)) {
                    $this->invalidConditions = true;
                    break;
                }
                $this->conditions[] = $option;
            }
        }
        $decisions = $data['decisions'] ?? [];
        $this->decisions = [];
        $allowed = $this->options->chargesToCheck + $this->options->discountsToCheck;
        $this->invalidDecisions = !is_array($decisions) || array_diff_key($decisions, $allowed) !== [];
        if (!$this->invalidDecisions) {
            foreach ($decisions as $key => $value) {
                if ($value === '') {
                    continue;
                }
                if (!is_string($key) || !in_array($value, ['0', '1'], true)) {
                    $this->invalidDecisions = true;
                    break;
                }
                $this->decisions[$key] = $value;
            }
        }
        $choices = $data['tariffs'] ?? [];
        $this->invalidTariffs = !is_array($choices) || array_diff_key($choices, $this->options->tariffChoices) !== [];
        $this->tariffChoices = [];
        foreach ($this->options->tariffChoices as $field => $allowed) {
            $choice = is_array($choices) ? ($choices[$field] ?? '') : '';
            if (is_string($choice) && in_array($choice, $allowed, true)) {
                $this->tariffChoices[$field] = $choice;
            } else {
                $this->invalidTariffs = true;
            }
        }
        $price = array_key_exists('indexPrice', $data) ? $data['indexPrice'] : '';
        $defaultMode = $this->requireIndexPrice || $price !== '' ? 'manual' : 'difference';
        $mode = array_key_exists('indexMode', $data) ? $data['indexMode'] : $defaultMode;
        $this->indexMode = is_string($mode) ? $mode : '';
        $this->indexPrice = '';
        if ($this->indexMode === 'manual') {
            $this->indexPrice = is_string($price) ? trim($price) : null;
        } elseif ($this->indexMode === 'period') {
            $this->indexFrom = is_string($data['indexFrom'] ?? null) ? $data['indexFrom'] : '';
            $this->indexTo = is_string($data['indexTo'] ?? null) ? $data['indexTo'] : '';
        } elseif ($this->usesHistory()) {
            // I periodi predefiniti dipendono dai mesi pubblicati, mai da date inviate dal browser.
            $this->indexTo = $this->history?->latestMonth() ?? '';
            $this->indexFrom = $this->indexMode === 'latest' ? $this->indexTo : ($this->history?->lastYearStart() ?? '');
        }

        return $this;
    }

    /** @return array<string, list<Required|Regex|In>> */
    public function getRules(): array
    {
        $rules = array_fill_keys(self::FIELDS, [
            new Required(message: Translate::t('Inserisci il consumo, anche se è zero.')),
            new Regex(
                pattern: '/^' . self::PATTERN . '$/D',
                message: Translate::t('Usa un valore positivo o zero, con massimo 9 cifre intere e 3 decimali.'),
                skipOnError: true,
            ),
        ]);
        $powerError = Translate::t('Inserisci una potenza in kW maggiore di zero, con al massimo tre decimali.');
        if ($this->options->domestic) {
            $rules['residence'] = [new In(['', '01', '02'], strict: true, message: Translate::t('Seleziona un valore valido.'))];
        }
        $rules['power'] = [];
        if ($this->options->needsPower()) {
            $rules['power'][] = new Required(message: Translate::t('Inserisci la potenza impegnata indicata in bolletta.'));
        }
        $rules['power'][] = new Regex(
            pattern: '/^' . self::POWER_PATTERN . '$/D',
            message: $powerError,
            incorrectInputMessage: $powerError,
            skipOnEmpty: static fn(mixed $value): bool => $value === '',
            skipOnError: true,
        );
        if ($this->options->needsStartMonth) {
            $rules['startMonth'] = [
                new Required(message: Translate::t('Inserisci il mese di attivazione.')),
                new Regex(
                    pattern: '/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D',
                    message: Translate::t('Usa un mese valido nel formato AAAA-MM.'),
                    skipOnError: true,
                ),
            ];
        }
        $modes = ['manual', 'year', 'latest', 'period'];
        if (!$this->requireIndexPrice) {
            $modes[] = 'difference';
        }
        $rules['indexMode'] = [new In(
            $modes,
            strict: true,
            message: Translate::t('Seleziona una modalità di calcolo valida.'),
        )];
        $message = Translate::t('Inserisci un valore in €/kWh da 0 a meno di 10, con al massimo 12 decimali.');
        $rules['indexPrice'] = [];
        if ($this->requireIndexPrice || $this->history?->latestMonth() !== null) {
            $rules['indexPrice'][] = new Required(
                message: Translate::t('Inserisci il valore dell’indice per stimare la spesa.'),
                when: fn(): bool => $this->indexMode === 'manual',
            );
        }
        $rules['indexPrice'][] = new Regex(
            pattern: '/^' . self::INDEX_PATTERN . '$/D',
            incorrectInputMessage: $message,
            message: $message,
            skipOnEmpty: static fn(mixed $value): bool => $value === '',
            skipOnError: true,
        );

        return $rules;
    }

    public function validate(): Result
    {
        $result = $this->validator->validate($this, $this->getRules());
        if ($this->invalidDecisions) {
            $result->addError(Translate::t('Verifica le scelte per le componenti e gli sconti di questa simulazione.'), valuePath: ['decisions']);
        }
        if ($this->invalidTariffs) {
            $result->addError(Translate::t('Seleziona solo i corrispettivi proposti per il tuo profilo.'), valuePath: ['tariffs']);
        }
        if ($this->invalidConditions) {
            $result->addError(Translate::t('Seleziona solo le condizioni proposte per questa simulazione.'), valuePath: ['conditions']);
        }
        if (!$this->options->hasEnergyPrice($this->decisions)) {
            $result->addError(Translate::t('Seleziona almeno una voce a consumo.'), valuePath: ['decisions']);
        }
        if ($this->power === '' && !$this->options->needsPower()
            && $this->options->needsOptionalPower($this->decisions, $this->conditions)) {
            $result->addError(Translate::t('Inserisci la potenza impegnata indicata in bolletta.'), valuePath: ['power']);
        }
        if ($this->usesHistory() && $this->toIndexPrice() === null) {
            $result->addError(
                Translate::t('Il periodo PUN deve includere solo mesi disponibili, consecutivi e in ordine cronologico.'),
                valuePath: [$this->indexMode === 'period' && $this->history?->latestMonth() !== null ? 'indexTo' : 'indexMode'],
            );
        }

        return $result;
    }

    public function toProfile(): ConsumptionProfile
    {
        return new ConsumptionProfile(
            BigDecimal::of(str_replace(',', '.', $this->f1)),
            BigDecimal::of(str_replace(',', '.', $this->f2)),
            BigDecimal::of(str_replace(',', '.', $this->f3)),
            $this->power === '' || $this->power === null ? null : BigDecimal::of(str_replace(',', '.', $this->power)),
            $this->conditions,
            $this->startMonth === '' ? null : $this->startMonth,
            $this->tariffChoices,
            $this->decisions,
            $this->residence === '' ? null : $this->residence === '01',
        );
    }

    public function toIndexPrice(): BigDecimal|BigRational|null
    {
        if ($this->usesHistory()) {
            return $this->history?->average($this->indexFrom, $this->indexTo);
        }

        return $this->indexPrice === '' || $this->indexPrice === null
            ? null
            : BigDecimal::of(str_replace(',', '.', $this->indexPrice));
    }

    public function usesHistory(): bool
    {
        return in_array($this->indexMode, ['year', 'latest', 'period'], true);
    }
}
