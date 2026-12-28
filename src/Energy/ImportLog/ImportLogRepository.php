<?php

declare(strict_types=1);

namespace App\Energy\ImportLog;

use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class ImportLogRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function start(string $importType = ImportLogEntity::CATALOG): ImportLogEntity
    {
        $log = new ImportLogEntity();
        $log->importType = $importType;
        $log->stampCreated(null);
        $this->db->createCommand()->insert('{{%energy_import_log}}', [
            'import_type' => $log->importType,
            'status' => $log->status,
            'started_at' => $log->createdAt,
            'created_at' => $log->createdAt,
            'updated_at' => $log->updatedAt,
        ])->execute();
        $log->id = (int) $this->db->getLastInsertId();

        return $log;
    }

    public function finish(ImportLogEntity $log): void
    {
        $log->stampUpdated(null);
        $this->db->createCommand()->update('{{%energy_import_log}}', [
            'catalog_id' => $log->catalogId,
            'file_name' => $log->fileName,
            'file_sha256' => $log->fileSha256,
            'finished_at' => $log->updatedAt,
            'updated_at' => $log->updatedAt,
            'status' => $log->status,
            'message' => $log->message,
            'read_count' => $log->read,
            'new_count' => $log->new,
            'changed_count' => $log->changed,
            'unchanged_count' => $log->unchanged,
            'removed_count' => $log->removed,
            'returned_count' => $log->returned,
        ], ['id' => $log->id])->execute();
    }
}
