<?php

declare(strict_types=1);

namespace App\Energy\Comparison;

use InvalidArgumentException;

final readonly class OfferComparator
{
    public function __construct(
        public Offer $first,
        public Offer $second,
    ) {
        if ($first->name === $second->name) {
            throw new InvalidArgumentException('Le offerte devono avere nomi distinti.');
        }
    }

    public function compare(ComparisonInput $input): Comparison
    {
        return new Comparison(
            $this->first->quote($input),
            $this->second->quote($input),
            $input->annualKwh,
            $input->months,
        );
    }
}
