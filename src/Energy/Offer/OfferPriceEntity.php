<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Shared\Data\BaseEntity;

final class OfferPriceEntity extends BaseEntity
{
    public function __construct(
        public string $kind,
        public string $component,
        public string $componentType,
        public string $unit,
        public string $amount,
        public ?string $macroArea = null,
        public ?string $priceType = null,
        public ?string $band = null,
        public ?string $consumptionFrom = null,
        public ?string $consumptionTo = null,
    ) {
        parent::__construct();
    }
}
