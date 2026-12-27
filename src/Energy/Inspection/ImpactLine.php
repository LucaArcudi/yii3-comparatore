<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

final readonly class ImpactLine
{
    public function __construct(
        public string $component,
        public string $band,
        public ImpactAmount $amount,
    ) {}
}
