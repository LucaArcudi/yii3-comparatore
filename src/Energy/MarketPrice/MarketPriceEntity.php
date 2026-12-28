<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use App\Shared\Data\BaseEntity;
use Brick\Math\BigDecimal;

final class MarketPriceEntity extends BaseEntity
{
    public const PUN = 'PUN';

    public function __construct(
        public readonly string $monthStart,
        public readonly BigDecimal $eurPerKwh,
        public readonly int $importLogId,
    ) {
        parent::__construct();
    }
}
