<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Shared\Data\GridFilter;
use Yiisoft\Validator\Rule\Date\Date;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Length;

final readonly class InspectionFilter extends GridFilter
{
    public function getRules(): array
    {
        return [
            'from' => [new Date(format: 'php:Y-m-d')],
            'to' => [new Date(format: 'php:Y-m-d')],
            'status' => [new In(['all', 'changed', 'review', ...InspectionResult::ALL], strict: true)],
            'name' => [new Length(max: 255)],
            'code' => [new Length(max: 64)],
        ];
    }

    /**
     * @param list<string> $editions
     * @return array<string, string>
     */
    public function forIndex(array $params, array $editions): array
    {
        $filters = $this->validate($params);
        if (!isset($params['from']) && !isset($params['to']) && isset($editions[0], $editions[1])) {
            $filters['from'] = $editions[1];
            $filters['to'] = $editions[0];
        }
        $filters['status'] ??= 'review';

        return $filters;
    }

    /**
     * @param array<string, string> $filters
     * @param list<string> $editions
     */
    public function validPair(array $filters, array $editions): bool
    {
        return isset($filters['from'], $filters['to'])
            && $filters['from'] < $filters['to']
            && in_array($filters['from'], $editions, true)
            && in_array($filters['to'], $editions, true);
    }
}
