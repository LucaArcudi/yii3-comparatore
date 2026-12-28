<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\Regex;

final readonly class MarketPriceFilter extends GridFilter
{
    public function getRules(): array
    {
        return array_fill_keys(['from', 'to'], [new Regex(pattern: '/^[1-9]\d{3}-(0[1-9]|1[0-2])$/D')]);
    }
}
