<?php

declare(strict_types=1);

namespace App\Energy\Comparison;

final readonly class Comparison
{
    public ?string $cheaper;
    public int $differenceCents;

    public function __construct(
        public Quote $left,
        public Quote $right,
        public int $annualKwh,
        public int $months,
    ) {
        $delta = $this->left->totalCents - $this->right->totalCents;
        $this->differenceCents = abs($delta);
        $this->cheaper = match ($delta <=> 0) {
            -1 => $left->name,
            0 => null,
            1 => $right->name,
        };
    }
}
