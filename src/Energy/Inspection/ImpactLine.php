<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

final readonly class ImpactLine
{
    /** @param string|null $component Nome della componente XML, nullo per l’indice ipotizzato. */
    public function __construct(
        public ?string $component,
        public string $band,
        public ImpactAmount $amount,
        public bool $discount = false,
        public bool $weighted = false,
        public ?string $tariff = null,
        public ?ImpactAmount $adjustedKwh = null,
    ) {}
}
