<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

/** Per ciascuna ipotesi la stessa scelta vale in entrambe le edizioni. */
final readonly class ImpactScenarios
{
    public function __construct(public ImpactResult $without, public ImpactResult $with) {}
}
