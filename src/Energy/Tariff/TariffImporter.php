<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use App\Energy\Catalog\OfferPortal;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\ImportLog\PriceChange;
use App\Shared\Services\HttpDownloader;
use DomainException;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class TariffImporter
{
    public function __construct(
        private ConnectionInterface $db,
        private TariffRepository $repository,
        private TariffReader $reader,
        private ImportLogRepository $logs,
        private TariffCsvReader $csv,
        private OfferPortal $portal,
        private HttpDownloader $http,
    ) {}

    /** @return iterable<ImportLogEntity> Una transazione e un log indipendenti per edizione. */
    public function run(?string $path = null, ?string $date = null, ?string $supplement = null): iterable
    {
        $dates = $path !== null || $date !== null ? [$date] : $this->reader->pending();
        $arera = $path === null && $supplement === null ? new AreraTariffs($this->http) : null;
        foreach ($dates as $edition) {
            yield $this->importEdition($path, $edition, $supplement, $arera);
        }
    }

    private function importEdition(?string $path, ?string $date, ?string $supplement, ?AreraTariffs $arera): ImportLogEntity
    {
        $log = $this->logs->start(ImportLogEntity::TARIFF);
        $locked = false;
        try {
            $locked = $this->repository->acquireLock();
            if (!$locked) {
                throw new DomainException('Importazione tariffe già in corso.');
            }
            if ($path !== null) {
                $log->fileName = mb_substr(basename($path), 0, 255);
                $content = $this->localCsv($path);
            } else {
                $log->fileName = 'PO_Parametri_Mercato_Libero_E_' . str_replace('-', '', (string) $date) . '.csv';
                if ($date === null || $date !== $this->csv->fileDate($log->fileName)) {
                    throw new DomainException('Data attesa nel formato AAAA-MM-GG.');
                }
                $content = $this->portal->tariffs($date);
            }
            $log->fileSha256 = hash('sha256', $content);
            $rates = $this->csv->read($log->fileName, $content, $supplement === null ? null : $this->localCsv($supplement));
            if ($date !== null && $date !== $rates->editionDate) {
                throw new DomainException('Data richiesta diversa da quella del CSV.');
            }
            $warning = null;
            $workbook = '';
            if ($arera !== null && ($rates->needsSupplement('pd') || $rates->needsSupplement('ppe'))) {
                try {
                    $rates = $rates->withArera($arera->forEdition($rates->editionDate));
                } catch (DomainException $error) {
                    $warning = $error->getMessage();
                }
                $workbook = $arera->fileName();
            }
            $this->db->transaction(function () use ($rates, $log, $warning, $workbook): void {
                $this->save($rates, $log, $warning, $workbook);
                $this->logs->finish($log);
            });
        } catch (Throwable $error) {
            $log->fail($error instanceof DomainException ? $error->getMessage() : 'Errore interno durante l’importazione tariffe.');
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
        if (!is_file($path) || !is_readable($path) || filesize($path) > 4194304) {
            throw new DomainException('CSV tariffe non leggibile o superiore a 4 MiB.');
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new DomainException('Lettura del CSV tariffe fallita.');
        }
        return $content;
    }

    private function save(TariffRates $rates, ImportLogEntity $log, ?string $warning, string $workbook): void
    {
        $current = $this->reader->forEdition($rates->editionDate);
        if ($warning !== null) {
            $rates = $rates->keepExistingPrices($current);
        }
        $log->read = count($rates->values);
        if (array_diff_key($current->values, $rates->values) !== []) {
            throw new DomainException('Il CSV perde parametri già acquisiti per la stessa edizione.');
        }
        $changes = [];
        foreach ($rates->values as $code => $value) {
            $source = $rates->supplements[$code] ?? TariffEntity::PORTAL;
            $new = !isset($current->values[$code]);
            if (!$new && $current->values[$code]->isEqualTo($value)
                && ($current->supplements[$code] ?? TariffEntity::PORTAL) === $source) {
                $log->unchanged++;
                continue;
            }
            $this->repository->save(new TariffEntity($rates->editionDate, $code, $value, $source, (int) $log->id), $new);
            $changes[] = new PriceChange(
                $rates->editionDate,
                $code,
                $value,
                $current->values[$code] ?? null,
                $source,
                $new ? null : ($current->supplements[$code] ?? TariffEntity::PORTAL),
            );
            if ($new) {
                $log->new++;
            } else {
                $log->changed++;
            }
        }
        $this->logs->savePrices((int) $log->id, $changes);
        $log->status = $log->unchanged === $log->read ? ImportLogEntity::SKIPPED : ImportLogEntity::IMPORTED;
        $log->message = sprintf('Tariffe %s. Nuove %d, rettificate %d, invariate %d.', $rates->editionDate, $log->new, $log->changed, $log->unchanged);
        foreach ($rates->supplements as $code => $source) {
            $log->message .= ' ' . strtoupper($code) . ' da ' . strtoupper($source) . '.';
        }
        if ($workbook !== '') {
            $log->message .= ' File ' . $workbook . '.';
        }
        if ($warning !== null) {
            $log->message .= ' [Avviso] ' . $warning;
        }
        if (!isset($rates->values['pd'], $rates->values['ppe'])) {
            $log->message .= ' PD o PPE mancanti. Il prossimo import automatico riproverà.';
        }
        if (!isset($rates->values['lambda'])) {
            $log->message .= ' [Avviso] Fattore di perdita (lambda) mancante. Il prossimo import automatico riproverà.';
        }
        $missing = $rates->missingDomestic();
        if ($missing !== []) {
            $log->message .= ' [Avviso] Parametri domestici mancanti (' . implode(', ', $missing) . '). Il prossimo import automatico riproverà.';
        }
    }
}
