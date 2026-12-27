<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use InvalidArgumentException;

final readonly class ConsumptionProfile
{
    public function __construct(
        public BigDecimal $f1,
        public BigDecimal $f2,
        public BigDecimal $f3,
    ) {
        if ($f1->isNegative() || $f2->isNegative() || $f3->isNegative()) {
            throw new InvalidArgumentException('I consumi devono essere non negativi.');
        }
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
