<?php

declare(strict_types=1);

namespace App\Energy\Comparison;

final readonly class Quote
{
    public int $totalCents;

    public function __construct(
        public string $name,
        public int $energyCents,
        public int $fixedCents,
        public int $discountCents,
    ) {
        $this->totalCents = $energyCents + $fixedCents - $discountCents;
    }
}
