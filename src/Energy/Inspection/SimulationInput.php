<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Offer\ConsumptionProfile;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Yiisoft\Validator\Result;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\RulesProviderInterface;
use Yiisoft\Validator\ValidatorInterface;

final class SimulationInput implements RulesProviderInterface
{
    public const FIELDS = ['f1', 'f2', 'f3'];
    public const PATTERN = '[0-9]{1,9}([.,][0-9]{1,3})?';

    public string $f1 = '4000';
    public string $f2 = '3000';
    public string $f3 = '3000';

    public function __construct(private readonly ValidatorInterface $validator) {}

    public function fill(array $data): self
    {
        foreach (self::FIELDS as $field) {
            $value = $data[$field] ?? null;
            $this->{$field} = is_string($value) ? trim($value) : '';
        }

        return $this;
    }

    /** @return array<string, list<Required|Regex>> */
    public function getRules(): array
    {
        return array_fill_keys(self::FIELDS, [
            new Required(message: Translate::t('Inserisci il consumo, anche se è zero.')),
            new Regex(
                pattern: '/^' . self::PATTERN . '$/D',
                message: Translate::t('Usa un valore positivo o zero, con massimo 9 cifre intere e 3 decimali.'),
                skipOnError: true,
            ),
        ]);
    }

    public function validate(): Result
    {
        return $this->validator->validate($this, $this->getRules());
    }

    public function toProfile(): ConsumptionProfile
    {
        return new ConsumptionProfile(
            BigDecimal::of(str_replace(',', '.', $this->f1)),
            BigDecimal::of(str_replace(',', '.', $this->f2)),
            BigDecimal::of(str_replace(',', '.', $this->f3)),
        );
    }
}
