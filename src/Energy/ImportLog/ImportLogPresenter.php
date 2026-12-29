<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Shared\Helpers\AppTime;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;

final readonly class ImportLogPresenter
{
    public function __construct(private array $data) {}

    /** @return array<string, string> */
    public static function types(): array
    {
        return [
            ImportLogEntity::CATALOG => Translate::t('Offerte'),
            ImportLogEntity::PUN => Translate::t('Storico PUN'),
            ImportLogEntity::TARIFF => Translate::t('Tariffe elettriche'),
            ImportLogEntity::ISTAT => Translate::t('Comuni ISTAT'),
        ];
    }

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

    public function startedAt(): string
    {
        return AppTime::formatLocal((string) $this->data['started_at'], withSeconds: true, empty: '–');
    }

    public function toDetailArray(): array
    {
        return [
            ...$this->data,
            'status' => $this->statusBadge(),
            'file_name' => $this->data['file_name'] ?? '–',
            'file_sha256' => $this->data['file_sha256'] ?? '–',
            'message' => $this->data['message'] ?? '–',
            'started_at' => $this->startedAt(),
            'finished_at' => AppTime::formatLocal((string) $this->data['finished_at'], withSeconds: true, empty: '–'),
        ];
    }
}
