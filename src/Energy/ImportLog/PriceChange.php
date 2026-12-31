<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use Brick\Math\BigDecimal;

final readonly class PriceChange
{
    public function __construct(
        public string $referenceDate,
        public string $code,
        public BigDecimal $amount,
        public ?BigDecimal $previousAmount = null,
        public ?string $source = null,
        public ?string $previousSource = null,
    ) {}
}
