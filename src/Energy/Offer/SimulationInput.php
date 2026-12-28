<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\MarketPrice\PunHistory;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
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
    public const INDEX_PATTERN = '[0-9]([.,][0-9]{1,12})?';

    public string $f1 = '4000';
    public string $f2 = '3000';
    public string $f3 = '3000';
    public ?string $indexPrice = '';
    public string $indexMode = 'difference';
    public string $indexFrom = '';
    public string $indexTo = '';
    private ?PunHistory $history = null;

    public function __construct(
        private readonly ValidatorInterface $validator,
        private readonly bool $requireIndexPrice = false,
    ) {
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
