<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;

final readonly class TariffFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'edition_date' => [new Date(format: 'php:Y-m-d')],
            'parameter_code' => [new Length(max: 32)],
            'source' => [new In(array_keys(TariffPresenter::sources()), strict: true)],
        ];
    }
}
