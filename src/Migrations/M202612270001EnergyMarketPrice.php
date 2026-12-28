<?php

declare(strict_types=1);

namespace App\Migrations;

final class M202612270001EnergyMarketPrice extends SqlSnapshotMigration
{
    protected function sqlFile(): string
    {
        return 'database/migrations/release_1_0_6.sql';
    }
}
