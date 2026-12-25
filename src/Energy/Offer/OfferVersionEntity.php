<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Shared\Data\BaseEntity;

final class OfferVersionEntity extends BaseEntity
{
    /** @param list<OfferPriceEntity> $prices */
    public function __construct(
        public int $offerId,
        public int $fromCatalogId,
        public string $contentHash,
        public string $sellerVat,
        public string $name,
        public string $customerType,
        public string $offerType,
        public string $validFrom,
        public string $validTo,
        public string $sourceXml,
        public array $prices,
        public ?int $id = null,
        public ?int $untilCatalogId = null,
    ) {
        parent::__construct();
    }
}
