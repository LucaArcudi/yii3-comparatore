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

    /** @param list<PriceChange> $changes */
    public function savePrices(int $logId, array $changes): void
    {
        foreach (array_chunk($changes, 400) as $batch) {
            $rows = [];
            foreach ($batch as $change) {
                $rows[] = [
                    'import_log_id' => $logId,
                    'reference_date' => $change->referenceDate,
                    'parameter_code' => $change->code,
                    'operation' => $change->previousAmount === null ? 'new' : 'changed',
                    'previous_amount' => $change->previousAmount === null ? null : (string) $change->previousAmount,
                    'amount' => (string) $change->amount,
                    'previous_source' => $change->previousSource,
                    'source' => $change->source,
                ];
            }
            $this->db->createCommand()->insertBatch('{{%energy_import_price_change}}', $rows)->execute();
        }
    }

    /** @param array<array-key, MunicipalityChange> $changes */
    public function saveMunicipalities(int $logId, array $changes): void
    {
        foreach (array_chunk($changes, 400, true) as $batch) {
            $rows = [];
            foreach ($batch as $code => $change) {
                $before = $change->previous;
                $after = $change->current;
                $rows[] = [
                    'import_log_id' => $logId,
                    'code' => (string) $code,
                    'operation' => $change->operation,
                    'previous_name' => $before?->name,
                    'previous_province_code' => $before?->provinceCode,
                    'previous_province_name' => $before?->provinceName,
                    'previous_province_abbr' => $before?->provinceAbbr,
                    'previous_region_code' => $before?->regionCode,
                    'previous_region_name' => $before?->regionName,
                    'name' => $after?->name,
                    'province_code' => $after?->provinceCode,
                    'province_name' => $after?->provinceName,
                    'province_abbr' => $after?->provinceAbbr,
                    'region_code' => $after?->regionCode,
                    'region_name' => $after?->regionName,
                ];
            }
            $this->db->createCommand()->insertBatch('{{%energy_import_municipality_change}}', $rows)->execute();
        }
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
