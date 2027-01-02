<?php

declare(strict_types=1);

namespace App\Migrations;

final class M202701020002EnergyCatalogHistory extends SqlSnapshotMigration
{
    protected function sqlFile(): string
    {
        return 'database/migrations/release_1_0_11.sql';
    }
}
