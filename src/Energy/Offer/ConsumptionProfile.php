<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

final readonly class ConsumptionProfile
{
    /**
     * @param list<string> $conditions
     * @param array<string,string> $tariffChoices
     * @param array<string,string> $fixedFees Scelte esplicite per quota, 1 inclusa e 0 esclusa.
     */
    public function __construct(
        public BigDecimal $f1,
        public BigDecimal $f2,
        public BigDecimal $f3,
        public ?BigDecimal $power = null,
        public array $conditions = [],
        public ?string $startMonth = null,
        public array $tariffChoices = [],
        public array $fixedFees = [],
        public ?bool $resident = null,
    ) {
        if ($f1->isNegative() || $f2->isNegative() || $f3->isNegative()) {
            throw new InvalidArgumentException('I consumi devono essere non negativi.');
        }
        if ($power !== null && !$power->isPositive()) {
            throw new InvalidArgumentException('La potenza impegnata deve essere positiva.');
        }
    }

    public function fixedFeeChoice(string $key): ?bool
    {
        return match ($this->fixedFees[$key] ?? null) {
            '1' => true,
            '0' => false,
            default => null,
        };
    }

    /** @param list<string> $pending */
    public function withFixedFees(array $pending, bool $include): self
    {
        return new self(
            $this->f1,
            $this->f2,
            $this->f3,
            $this->power,
            $this->conditions,
            $this->startMonth,
            $this->tariffChoices,
            array_fill_keys($pending, $include ? '1' : '0') + $this->fixedFees,
            $this->resident,
        );
    }

    public function kwh(string $band = 'F0'): BigDecimal
    {
        return match ($band) {
            'F0' => $this->f1->plus($this->f2)->plus($this->f3),
            'F1' => $this->f1,
            'F2' => $this->f2,
            'F3' => $this->f3,
            'F23' => $this->f2->plus($this->f3),
            default => throw new InvalidArgumentException('Fascia non supportata.'),
        };
    }
}
