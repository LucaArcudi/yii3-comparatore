<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;

final readonly class MunicipalityFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'municipality' => [new Length(max: 150)],
            'province' => [new Length(max: 150)],
            'region' => [new Length(max: 100)],
            'active' => [new In(['0', '1'], strict: true)],
        ];
    }
}
