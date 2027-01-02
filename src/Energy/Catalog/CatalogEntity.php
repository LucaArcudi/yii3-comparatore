<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Shared\Data\BaseEntity;

final class CatalogEntity extends BaseEntity
{
    public function __construct(
        public string $editionDate,
        public string $fileName,
        public string $fileSha256,
        public ?int $id = null,
        public bool $isBackfill = false,
    ) {
        parent::__construct();
    }
}
