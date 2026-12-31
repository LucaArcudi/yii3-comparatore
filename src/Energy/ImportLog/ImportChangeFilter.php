<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;

final readonly class ImportChangeFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'operation' => [new In(['new', 'changed', 'removed', 'returned'], strict: true)],
            'search' => [new Length(max: 255)],
        ];
    }
}
