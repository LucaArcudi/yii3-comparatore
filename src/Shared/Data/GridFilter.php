<?php

declare(strict_types=1);

namespace App\Shared\Data;

use Yiisoft\Validator\RulesProviderInterface;
use Yiisoft\Validator\ValidatorInterface;

/** Filtri a valore singolo per gli elenchi Grid. */
abstract readonly class GridFilter implements RulesProviderInterface
{
    public function __construct(private ValidatorInterface $validator) {}

    abstract public function getRules(): array;

    /** @return array<string, string> */
    public function validate(array $params): array
    {
        $rules = $this->getRules();
        $filters = [];
        foreach ($rules as $name => $fieldRules) {
            $value = $params[$name] ?? null;
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $value = trim($value);
            if ($this->validator->validate($value, $fieldRules)->isValid()) {
                $filters[(string) $name] = $value;
            }
        }

        $sort = $params['sort'] ?? null;
        if (is_string($sort) && preg_match('/^-?[a-z_]{1,40}$/D', $sort)) {
            $filters['sort'] = $sort;
        }
        foreach (['page', 'previous-page'] as $name) {
            $page = $params[$name] ?? null;
            if (is_string($page) && preg_match('/^[1-9]\d{0,7}$/D', $page)) {
                $filters[$name] = $page;
            }
        }

        return $filters;
    }
}
