<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use App\Shared\Data\BaseEntity;
use Brick\Math\BigDecimal;

final class TariffEntity extends BaseEntity
{
    public const PORTAL = 'portal';
    public const ARERA = 'arera';
    public const SEN = 'sen';
    public const CSV = 'csv';

    public function __construct(
        public readonly string $editionDate,
        public readonly string $code,
        public readonly BigDecimal $amount,
        public readonly string $source,
        public readonly int $importLogId,
    ) {
        parent::__construct();
    }
}
