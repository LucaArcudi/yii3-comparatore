<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use Brick\Math\BigDecimal;

final readonly class ComparedOffer
{
    /** @param list<string> $warnings */
    public function __construct(
        public int $id,
        public int $version,
        public string $code,
        public string $name,
        public string $seller,
        public string $priceType,
        public string $validTo,
        public string $channels,
        public string $payment,
        public array $warnings,
        public OfferQuote $quote,
        public ?BigDecimal $saving,
    ) {}
}
