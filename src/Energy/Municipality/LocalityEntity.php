<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Shared\Data\BaseEntity;

final class LocalityEntity extends BaseEntity
{
    public function __construct(
        public readonly string $code,
        public readonly string $municipalityCode,
        public readonly string $name,
    ) {
        parent::__construct();
    }
}
