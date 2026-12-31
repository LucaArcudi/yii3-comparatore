<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use App\Energy\Catalog\OfferPortal;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\ImportLog\PriceChange;
use Brick\Math\BigDecimal;
use DomainException;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class PunImporter
{
    public function __construct(
        private ConnectionInterface $db,
        private MarketPriceRepository $repository,
        private MarketPriceReader $reader,
        private ImportLogRepository $logs,
        private PunCsvReader $csv,
        private OfferPortal $portal,
    ) {}

    public function run(?string $path = null): ImportLogEntity
    {
        $log = $this->logs->start(ImportLogEntity::PUN);
        $locked = false;
        try {
            $locked = $this->repository->acquireLock();
            if (!$locked) {
                throw new DomainException('Importazione PUN già in corso.');
            }
            if ($path === null) {
                [$log->fileName, $content] = $this->portal->historicalPrices();
            } else {
                $log->fileName = mb_substr(basename($path), 0, 255);
                $content = $this->localCsv($path);
            }
            $log->fileSha256 = hash('sha256', $content);
            $prices = $this->csv->read($content);
            $log->read = count($prices);
            $this->db->transaction(function () use ($prices, $log): void {
                $this->save($prices, $log);
                $this->logs->finish($log);
            });
        } catch (Throwable $error) {
            $log->fail($error instanceof DomainException ? $error->getMessage() : 'Errore interno durante l’importazione PUN.');
            $this->logs->finish($log);
            if (!$error instanceof DomainException) {
                throw $error;
            }
        } finally {
            if ($locked) {
                $this->repository->releaseLock();
            }
        }

        return $log;
    }

    private function localCsv(string $path): string
    {
        $file = realpath($path);
        if ($file === false || !is_file($file) || !is_readable($file) || filesize($file) > 4194304) {
            throw new DomainException('CSV PUN non leggibile o superiore a 4 MiB.');
        }
        $content = file_get_contents($file);
        if ($content === false) {
            throw new DomainException('Lettura del CSV PUN fallita.');
        }

        return $content;
    }

    /** @param non-empty-array<string, BigDecimal> $prices */
    private function save(array $prices, ImportLogEntity $log): void
    {
        $current = $this->reader->punHistory()->prices;
        if (array_diff_key($current, $prices) !== []) {
            throw new DomainException('Il CSV non comprende tutti i mesi già importati.');
        }
        $changes = [];
        foreach ($prices as $month => $value) {
            $price = new MarketPriceEntity($month . '-01', $value, (int) $log->id);
            if (!isset($current[$month])) {
                $this->repository->create($price);
                $log->new++;
            } elseif (!$current[$month]->isEqualTo($value)) {
                $this->repository->update($price);
                $log->changed++;
            } else {
                $log->unchanged++;
                continue;
            }
            $changes[] = new PriceChange(
                $price->monthStart,
                MarketPriceEntity::PUN,
                $value,
                $current[$month] ?? null,
            );
        }
        $this->logs->savePrices((int) $log->id, $changes);
        $log->status = $log->unchanged === $log->read ? ImportLogEntity::SKIPPED : ImportLogEntity::IMPORTED;
        $log->message = sprintf(
            'PUN da %s a %s. Mensilità nuove %d, rettificate %d, invariate %d.',
            array_key_first($prices),
            array_key_last($prices),
            $log->new,
            $log->changed,
            $log->unchanged,
        );
    }
}
