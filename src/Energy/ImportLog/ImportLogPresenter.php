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
            ImportLogEntity::LOCALITY => Translate::t('Località ISTAT'),
        ];
    }

    public static function title(?string $type): string
    {
        return $type === null
            ? Translate::t('Log importazioni')
            : Translate::t('Importazioni Energy') . ' · ' . self::types()[$type];
    }

    /** @return array<string,string> */
    public static function counters(?string $type): array
    {
        $read = match ($type) {
            ImportLogEntity::CATALOG => Translate::t('Offerte lette'),
            ImportLogEntity::PUN => Translate::t('Mensilità lette'),
            ImportLogEntity::TARIFF => Translate::t('Tariffe lette'),
            ImportLogEntity::ISTAT => Translate::t('Comuni letti'),
            ImportLogEntity::LOCALITY => Translate::t('Località lette'),
            default => Translate::t('Lette'),
        };
        if ($type === ImportLogEntity::ISTAT) {
            return [
                'read' => $read,
                'new' => Translate::t('Nuovi'),
                'changed' => Translate::t('Modificati'),
                'unchanged' => Translate::t('Invariati'),
                'removed' => Translate::t('Cessati'),
                'returned' => Translate::t('Riattivati'),
            ];
        }

        return [
            'read' => $read,
            'new' => Translate::t('Nuove'),
            'changed' => in_array($type, [ImportLogEntity::PUN, ImportLogEntity::TARIFF], true)
                ? Translate::t('Rettificate') : Translate::t('Modificate'),
            'unchanged' => Translate::t('Invariate'),
            'removed' => Translate::t('Uscite'),
            'returned' => Translate::t('Rientrate'),
        ];
    }

    /** @return array<string,string> */
    public static function operations(string $type): array
    {
        return match ($type) {
            ImportLogEntity::CATALOG, ImportLogEntity::LOCALITY => [
                'new' => Translate::t('Nuova'),
                'changed' => Translate::t('Modificata'),
                'removed' => Translate::t('Uscita'),
                'returned' => Translate::t('Rientrata'),
            ],
            ImportLogEntity::ISTAT => [
                'new' => Translate::t('Nuovo'),
                'changed' => Translate::t('Modificato'),
                'removed' => Translate::t('Cessato'),
                'returned' => Translate::t('Riattivato'),
            ],
            default => ['new' => Translate::t('Nuova'), 'changed' => Translate::t('Rettificata')],
        };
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
