<?php

declare(strict_types=1);

namespace App\Migrations;

final class M202612310001EnergyImportReports extends SqlSnapshotMigration
{
    protected function sqlFile(): string
    {
        return 'database/migrations/release_1_0_9.sql';
    }
}
