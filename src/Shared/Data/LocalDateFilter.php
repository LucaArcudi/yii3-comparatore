<?php

declare(strict_types=1);

namespace App\Shared\Data;

use App\Shared\Helpers\AppTime;
use Yiisoft\Data\Reader\Filter\AndX;
use Yiisoft\Data\Reader\Filter\GreaterThanOrEqual;
use Yiisoft\Data\Reader\Filter\LessThan;

final class LocalDateFilter
{
    public static function forUtcColumn(string $column, string $day): AndX
    {
        [$start, $end] = AppTime::utcRangeForDay($day);

        return new AndX(
            new GreaterThanOrEqual($column, $start),
            new LessThan($column, $end),
        );
    }
}
