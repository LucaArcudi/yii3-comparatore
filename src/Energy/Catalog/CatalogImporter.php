<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\Offer\OfferEntity;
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

    private function import(CatalogInput $input, ImportLogEntity $log, ?int $expectedCount): void
    {
        $path = $input->localPath === null ? $this->portal->download($input) : realpath($input->localPath);
        if ($path === false || !is_file($path) || !is_readable($path)) {
            throw new DomainException('File locale non leggibile.');
        }

        try {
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

            $latest = $this->catalogs->latestDate();
            if ($latest !== null && $input->editionDate < $latest) {
                throw new DomainException("Edizione precedente all'ultimo catalogo. Importare in ordine cronologico.");
            }

            $catalog = new CatalogEntity($input->editionDate, $input->fileName, $hash);
            $this->db->transaction(function () use ($catalog, $path, $log, $expectedCount): void {
                $catalogId = $this->catalogs->create($catalog);
                $this->importOffers($path, $catalogId, $log, $expectedCount);
                if (hash_file('sha256', $path) !== $catalog->fileSha256) {
                    throw new DomainException('Il file è cambiato durante la lettura.');
                }

                $log->catalogId = $catalogId;
                $log->status = ImportLogEntity::IMPORTED;
                $this->logs->finish($log);
            });
        } finally {
            if ($input->localPath === null) {
                unlink($path);
            }
        }
    }

    private function importOffers(string $path, int $catalogId, ImportLogEntity $log, ?int $expectedCount): void
    {
        $remaining = $this->reader->activeVersions();
        $previousCount = count($remaining);
        foreach ($this->xml->offers($path) as $input) {
            ++$log->read;
            $previous = $remaining[$input->code] ?? null;
            unset($remaining[$input->code]);

            if ($previous !== null) {
                if ($previous['hash'] === $input->contentHash) {
                    ++$log->unchanged;
                    continue;
                }
                $offerId = $previous['id'];
                $this->offers->closeVersions([$previous['versionId']], $catalogId);
                ++$log->changed;
            } else {
                $offerId = $previousCount === 0 ? null : $this->offers->findIdByCode($input->code);
                if ($offerId === null) {
                    $offerId = $this->offers->create(new OfferEntity($input->code));
                    ++$log->new;
                } else {
                    ++$log->returned;
                }
            }

            try {
                $version = $input->toVersion($offerId, $catalogId);
            } catch (DomainException $error) {
                throw new DomainException("Offerta $input->code. " . $error->getMessage(), previous: $error);
            }
            $this->offers->createVersion($version);
        }

        // L'assenza ha significato solo dopo aver validato l'intero documento.
        $log->removed = count($remaining);
        if ($expectedCount !== null && $log->read !== $expectedCount) {
            throw new DomainException("Attese $expectedCount offerte, lette $log->read.");
        }
        if ($expectedCount === null && $log->removed * 100 > $previousCount * self::MAX_REMOVED_PERCENT) {
            throw new DomainException(
                "Possibile catalogo parziale. Mancano $log->removed offerte su $previousCount. "
                . 'Controllare il file e indicare --expected-count sul singolo XML verificato.',
            );
        }

        $this->offers->closeVersions(array_column($remaining, 'versionId'), $catalogId);
    }
}
