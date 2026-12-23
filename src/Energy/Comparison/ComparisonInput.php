<?php

declare(strict_types=1);

namespace App\Energy\Comparison;

use App\Shared\Data\InputValue;
use InvalidArgumentException;

final readonly class ComparisonInput
{
    public const TERMS = [12, 24];
    private const MAX_KWH = 50_000;

    public function __construct(
        public int $annualKwh,
        public int $months,
    ) {
        if ($annualKwh < 0 || $annualKwh > self::MAX_KWH) {
            throw new InvalidArgumentException('Il consumo annuo deve essere compreso tra 0 e 50.000 kWh.');
        }

        if (!in_array($months, self::TERMS, true)) {
            throw new InvalidArgumentException('La durata deve essere di 12 o 24 mesi.');
        }
    }

    public static function fromParameters(mixed $kwh, mixed $months): self
    {
        return new self(self::parse($kwh, 'kwh'), self::parse($months, 'months'));
    }

    private static function parse(mixed $raw, string $field): int
    {
        if (!is_string($raw) && !is_int($raw)) {
            throw new InvalidArgumentException("Parametro mancante o non valido: $field.");
        }

        $value = InputValue::intOrBoundary($raw);
        if ($value === null || (string) $value !== (string) $raw) {
            throw new InvalidArgumentException("È richiesto un numero intero per $field.");
        }

        return $value;
    }
}
