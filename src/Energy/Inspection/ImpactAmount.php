<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final readonly class ImpactAmount
{
    public function __construct(
        public BigDecimal $before,
        public BigDecimal $after,
    ) {}

    /** @param list<self> $amounts */
    public static function sum(array $amounts): self
    {
        $before = $after = BigDecimal::zero();
        foreach ($amounts as $amount) {
            $before = $before->plus($amount->before);
            $after = $after->plus($amount->after);
        }

        return new self($before, $after);
    }

    public function difference(): BigDecimal
    {
        return $this->after->minus($this->before);
    }

    public function percentage(): ?BigDecimal
    {
        return $this->before->isZero() ? null
            : $this->difference()->multipliedBy(100)->dividedBy($this->before, 2, RoundingMode::HalfUp);
    }

    public function monthlyDifference(): BigDecimal
    {
        return $this->difference()->dividedBy(12, 2, RoundingMode::HalfUp);
    }
}
