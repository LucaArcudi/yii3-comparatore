<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\Offer\OfferEntity;
use App\Energy\Offer\OfferInput;
use App\Energy\Offer\OfferReader;
use App\Energy\Offer\OfferRepository;
use DomainException;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class CatalogImporter
{
    private const MAX_REMOVED_PERCENT = 25;

    public function __construct(
        private ConnectionInterface $db,
        private CatalogRepository $catalogs,
        private OfferReader $reader,
        private OfferRepository $offers,
        private ImportLogRepository $logs,
        private CatalogXmlReader $xml,
        private OfferPortal $portal,
    ) {}

    /**
     * @param list<string> $paths
     * @return list<ImportLogEntity>
     */
    public function run(array $paths = [], ?int $expectedCount = null): array
    {
        $log = $this->logs->start();
        $results = [$log];
        $locked = false;
        try {
            $locked = $this->catalogs->acquireLock();
            if (!$locked) {
                throw new DomainException("Un'altra importazione è già in corso.");
            }
            if ($expectedCount !== null && ($expectedCount < 1 || count($paths) !== 1)) {
                throw new DomainException('--expected-count richiede un numero positivo e un solo file locale.');
            }

            $inputs = $paths === []
                ? $this->portal->pending($this->catalogs->latestDate())
                : CatalogInput::localFiles($paths);
            if ($inputs === []) {
                $log->status = ImportLogEntity::SKIPPED;
                $log->message = 'Nessuna nuova edizione disponibile.';
                $this->logs->finish($log);
            }

            foreach ($inputs as $i => $input) {
                if ($i > 0) {
                    $log = $this->logs->start();
                    $results[] = $log;
                }
                $log->fileName = $input->fileName;
                $this->import($input, $log, $expectedCount);
            }
        } catch (Throwable $error) {
            $log->fail($error instanceof DomainException ? $error->getMessage() : 'Errore interno durante l’importazione.');
            $this->logs->finish($log);
            if (!$error instanceof DomainException) {
                throw $error;
            }
        } finally {
            if ($locked) {
                $this->catalogs->releaseLock();
            }
        }

        return $results;
    }

    public function prepend(CatalogInput $input, string $nextDate, ?int $expectedCount = null): ImportLogEntity
    {
        $log = $this->logs->start();
        $log->fileName = $input->fileName;
        try {
            $this->import($input, $log, $expectedCount, $nextDate);
        } catch (Throwable $error) {
            $log->fail($error instanceof DomainException ? $error->getMessage() : 'Errore interno durante il recupero storico.');
            $this->logs->finish($log);
            if (!$error instanceof DomainException) {
                throw $error;
            }
        }

        return $log;
    }

    private function import(
        CatalogInput $input,
        ImportLogEntity $log,
        ?int $expectedCount,
        ?string $nextDate = null,
    ): void {
        $path = $input->localPath === null ? $this->portal->download($input) : realpath($input->localPath);
        if ($path === false || !is_file($path) || !is_readable($path)) {
            throw new DomainException('File locale non leggibile.');
        }

        $locked = false;
        try {
            // Durante lo storico il download non deve tenere occupato il lock del cron.
            if ($nextDate !== null) {
                $locked = $this->catalogs->acquireLock();
                if (!$locked) {
                    throw new DomainException("Un'altra importazione è già in corso.");
                }
            }
            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                throw new DomainException('Impossibile calcolare l’impronta del file.');
            }
            $log->fileSha256 = $hash;
            $existing = $this->catalogs->findByDate($input->editionDate);
            if ($existing !== null) {
                if ($existing->fileSha256 !== $hash) {
                    throw new DomainException('Edizione già importata con contenuto diverso.');
                }
                $log->catalogId = $existing->id;
                $log->status = ImportLogEntity::SKIPPED;
                $log->message = 'Edizione già importata.';
                $this->logs->finish($log);
                return;
            }

            $nextId = null;
            if ($nextDate !== null) {
                $nextId = $this->catalogs->findByDate($nextDate)?->id;
                if ($nextId === null || $nextDate !== $this->catalogs->oldestDate() || $input->editionDate >= $nextDate) {
                    throw new DomainException('La prima edizione è cambiata. Rilanciare il recupero storico.');
                }
            } elseif (($latest = $this->catalogs->latestDate()) !== null && $input->editionDate < $latest) {
                throw new DomainException("Edizione precedente all'ultimo catalogo. Importare in ordine cronologico.");
            }

            $catalog = new CatalogEntity($input->editionDate, $input->fileName, $hash, isBackfill: $nextId !== null);
            $this->db->transaction(function () use ($catalog, $path, $log, $expectedCount, $nextId): void {
                $catalogId = $this->catalogs->create($catalog);
                if ($nextId === null) {
                    $this->importOffers($path, $catalogId, $catalog->editionDate, $log, $expectedCount);
                } else {
                    $this->prependOffers($path, $catalogId, $catalog->editionDate, $nextId, $log, $expectedCount);
                }
                if (hash_file('sha256', $path) !== $catalog->fileSha256) {
                    throw new DomainException('Il file è cambiato durante la lettura.');
                }

                $log->catalogId = $catalogId;
                $log->status = ImportLogEntity::IMPORTED;
                $this->logs->finish($log);
            });
        } finally {
            if ($locked) {
                $this->catalogs->releaseLock();
            }
            if ($input->localPath === null) {
                unlink($path);
            }
        }
    }

    private function importOffers(
        string $path,
        int $catalogId,
        string $date,
        ImportLogEntity $log,
        ?int $expectedCount,
    ): void {
        $remaining = $this->reader->versionsForImport();
        $previousCount = count($remaining);
        foreach ($this->xml->offers($path) as $input) {
            ++$log->read;
            $key = OfferEntity::key($input->code, $input->sellerVat);
            $previous = $remaining[$key] ?? null;
            unset($remaining[$key]);

            if ($previous !== null) {
                if ($previous['hash'] === $input->contentHash) {
                    ++$log->unchanged;
                    continue;
                }
                $offerId = $previous['id'];
                $this->offers->closeVersions([$previous['versionId']], $catalogId);
                ++$log->changed;
            } else {
                $offerId = $previousCount === 0 ? null : $this->offers->findIdByCode($input->code, $input->sellerVat);
                if ($offerId === null) {
                    $offerId = $this->offers->create(new OfferEntity($input->code, $input->sellerVat));
                    ++$log->new;
                } else {
                    ++$log->returned;
                }
            }

            $this->saveVersion($input, $offerId, $catalogId);
        }

        $log->removed = count($remaining);
        // Si chiude solo per assenza dal documento. Le scadenze spiegano i ricambi di fine mese.
        $allExpired = $remaining !== [] && max(array_column($remaining, 'end')) < $date;
        $this->checkCount($log->read, $expectedCount, $allExpired ? 0 : $log->removed, $previousCount);
        $this->offers->closeVersions(array_column($remaining, 'versionId'), $catalogId);
    }

    private function prependOffers(
        string $path,
        int $catalogId,
        string $date,
        int $nextId,
        ImportLogEntity $log,
        ?int $expectedCount,
    ): void {
        $remaining = $this->reader->versionsForImport($nextId);
        $nextCount = count($remaining);
        $extend = [];
        $returns = [];
        $changed = $removed = 0;
        foreach ($this->xml->offers($path) as $input) {
            ++$log->read;
            $key = OfferEntity::key($input->code, $input->sellerVat);
            $next = $remaining[$key] ?? null;
            unset($remaining[$key]);

            if ($next !== null) {
                if ($next['hash'] === $input->contentHash) {
                    $extend[] = $next['versionId'];
                    continue;
                }
                $offerId = $next['id'];
                ++$changed;
            } else {
                ++$removed;
                $offerId = $this->offers->findIdByCode($input->code, $input->sellerVat);
                if ($offerId === null) {
                    $offerId = $this->offers->create(new OfferEntity($input->code, $input->sellerVat));
                } else {
                    // L'offerta era assente nell'edizione successiva. La prima apparizione nota diventa un rientro.
                    $returnId = $this->offers->firstCatalogId($offerId);
                    $returns[$returnId] = ($returns[$returnId] ?? 0) + 1;
                }
            }
            $this->saveVersion($input, $offerId, $catalogId, $nextId);
        }

        $allFuture = $remaining !== [] && min(array_column($remaining, 'start')) > $date;
        $this->checkCount($log->read, $expectedCount, $allFuture ? 0 : count($remaining), $nextCount);
        $this->offers->extendVersions($extend, $catalogId);
        $this->logs->updateCatalogChanges($nextId, count($remaining), $changed, count($extend), $removed);
        foreach ($returns as $returnId => $count) {
            $this->logs->markReturns($returnId, $count);
        }
        $log->new = $log->read;
        $log->message = 'Recupero storico. Variazioni calcolate in ordine di edizione.';
    }

    private function saveVersion(OfferInput $input, int $offerId, int $catalogId, ?int $untilId = null): void
    {
        try {
            $version = $input->toVersion($offerId, $catalogId, $untilId);
        } catch (DomainException $error) {
            throw new DomainException("Offerta $input->code. " . $error->getMessage(), previous: $error);
        }
        $this->offers->createVersion($version);
    }

    private function checkCount(int $read, ?int $expectedCount, int $missing, int $total): void
    {
        if ($expectedCount !== null && $read !== $expectedCount) {
            throw new DomainException("Attese $expectedCount offerte, lette $read.");
        }
        if ($expectedCount === null && $missing * 100 > $total * self::MAX_REMOVED_PERCENT) {
            throw new DomainException(
                "Possibile catalogo parziale. Mancano $missing offerte su $total. "
                . 'Controllare il file e indicare --expected-count sul singolo XML verificato.',
            );
        }
    }
}
