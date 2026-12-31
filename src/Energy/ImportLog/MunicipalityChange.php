<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Energy\Municipality\MunicipalityEntity;

final readonly class MunicipalityChange
{
    public function __construct(
        public string $operation,
        public ?MunicipalityEntity $previous,
        public ?MunicipalityEntity $current,
    ) {}
}
