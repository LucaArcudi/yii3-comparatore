<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Energy\Catalog\CatalogPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;

final readonly class ImportLogPresenter
{
    public function __construct(private array $data) {}

    public static function statuses(): array
    {
        return [
            ImportLogEntity::IMPORTED => Translate::t('Importato'),
            ImportLogEntity::SKIPPED => Translate::t('Saltato'),
            ImportLogEntity::FAILED => Translate::t('Fallito'),
            ImportLogEntity::RUNNING => Translate::t('In corso'),
        ];
    }

    public function statusBadge(): string
    {
        $status = (string) $this->data['status'];
        $tone = match ($status) {
            ImportLogEntity::IMPORTED => 'success',
            ImportLogEntity::FAILED => 'danger',
            ImportLogEntity::RUNNING => 'info',
            default => 'secondary',
        };

        return Badge::render((string) (self::statuses()[$status] ?? $status), $tone);
    }

    public function toDetailArray(): array
    {
        return [
            ...$this->data,
            'status' => $this->statusBadge(),
            'file_name' => $this->data['file_name'] ?? '–',
            'file_sha256' => $this->data['file_sha256'] ?? '–',
            'message' => $this->data['message'] ?? '–',
            'started_at' => CatalogPresenter::date((string) $this->data['started_at'], true),
            'finished_at' => CatalogPresenter::date((string) $this->data['finished_at'], true),
        ];
    }
}
