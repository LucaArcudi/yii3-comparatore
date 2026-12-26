<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

final readonly class InspectionResult
{
    // Ogni codice ha un solo esito. I filtri riuniscono gli esiti senza duplicare i codici.
    public const REVIEW = ['price', 'commercial', 'mixed', 'format'];
    public const CHANGED = [...self::REVIEW, 'dates'];
    public const ALL = [...self::CHANGED, 'new', 'returned', 'removed', 'unchanged'];

    /** @param list<InspectionChange> $changes */
    public function __construct(
        public string $status,
        public array $changes = [],
    ) {}

    /** @param list<InspectionChange> $changes */
    public static function modified(array $changes): self
    {
        if ($changes === []) {
            return new self('unchanged');
        }
        $categories = [];
        foreach ($changes as $change) {
            $categories[$change->category()] = true;
        }

        return new self(match (true) {
            isset($categories['price'], $categories['commercial']) => 'mixed',
            isset($categories['price']) => 'price',
            isset($categories['commercial']) => 'commercial',
            isset($categories['format']) => 'format',
            default => 'dates',
        }, $changes);
    }

    /** @return list<string> */
    public function paths(): array
    {
        $paths = [];
        foreach ($this->changes as $change) {
            $paths[$change->path] = true;
        }

        return array_keys($paths);
    }
}
