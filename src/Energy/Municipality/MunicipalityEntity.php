<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Shared\Data\BaseEntity;

final class MunicipalityEntity extends BaseEntity
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $provinceCode,
        public readonly string $provinceName,
        public readonly string $provinceAbbr,
        public readonly string $regionCode,
        public readonly string $regionName,
    ) {
        parent::__construct();
    }

    public function label(): string
    {
        return $this->name . ' (' . $this->provinceAbbr . ') · ' . $this->code;
    }
}
