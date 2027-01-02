<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use App\Shared\Data\BaseEntity;

final class ImportLogEntity extends BaseEntity
{
    public const CATALOG = 'catalog';
    public const PUN = 'pun';
    public const TARIFF = 'tariff';
    public const ISTAT = 'istat';
    public const LOCALITY = 'locality';
    public const TYPES_WITH_REMOVALS = [self::CATALOG, self::ISTAT, self::LOCALITY];

    public const RUNNING = 'running';
    public const IMPORTED = 'imported';
    public const SKIPPED = 'skipped';
    public const FAILED = 'failed';

    public ?int $id = null;
    public string $importType = self::CATALOG;
    public ?int $catalogId = null;
    public ?string $fileName = null;
    public ?string $fileSha256 = null;
    public string $status = self::RUNNING;
    public ?string $message = null;
    public int $read = 0;
    public int $new = 0;
    public int $changed = 0;
    public int $unchanged = 0;
    public int $removed = 0;
    public int $returned = 0;

    public function fail(string $message): void
    {
        $this->status = self::FAILED;
        $this->message = $message;
        // Dopo il rollback rimane solo il numero dei record letti.
        $this->catalogId = null;
        $this->new = $this->changed = $this->unchanged = $this->removed = $this->returned = 0;
    }
}
