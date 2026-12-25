<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\Length;

final readonly class CatalogFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'edition_date' => [new Date(format: 'php:Y-m-d')],
            'file_name' => [new Length(max: 255)],
        ];
    }
}
