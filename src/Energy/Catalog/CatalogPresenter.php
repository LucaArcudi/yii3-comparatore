<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Shared\Helpers\AppTime;
use DateTimeImmutable;

final readonly class CatalogPresenter
{
    public function __construct(private array $data) {}

    // Data di edizione o validità commerciale, come riportata dalla fonte.
    public static function date(?string $value, bool $withTime = false): string
    {
        if ($value === null || $value === '') {
            return '–';
        }

        return (new DateTimeImmutable($value))->format($withTime ? 'd/m/Y H:i:s' : 'd/m/Y');
    }

    public function importedAt(): string
    {
        return AppTime::formatLocal((string) $this->data['created_at'], withSeconds: true, empty: '–');
    }

    public function toDetailArray(): array
    {
        return [
            'edition_date' => self::date((string) $this->data['edition_date']),
            'read_count' => $this->data['read_count'] ?? '–',
            'created_at' => $this->importedAt(),
            'file_name' => $this->data['file_name'],
            'file_sha256' => $this->data['file_sha256'],
        ];
    }
}
