<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Shared\Data\BaseEntity;

final class OfferEntity extends BaseEntity
{
    public function __construct(
        public string $code,
        public ?int $id = null,
    ) {
        parent::__construct();
    }
}
