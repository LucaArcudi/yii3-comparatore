<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;

final readonly class ImportLogFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'import_type' => [new In(array_keys(ImportLogPresenter::types()), strict: true)],
            'started_at' => [new Date(format: 'php:Y-m-d')],
            'file_name' => [new Length(max: 255)],
            'status' => [new In(array_keys(ImportLogPresenter::statuses()))],
        ];
    }
}
