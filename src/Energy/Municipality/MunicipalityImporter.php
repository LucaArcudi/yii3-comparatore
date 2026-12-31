<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
use App\Energy\ImportLog\MunicipalityChange;
use App\Shared\Services\HttpDownloader;
use DomainException;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class MunicipalityImporter
{
    private const URL = 'https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.xlsx';

    public function __construct(
        private ConnectionInterface $db,
        private MunicipalityRepository $repository,
        private MunicipalityReader $reader,
        private ImportLogRepository $logs,
        private IstatWorkbook $workbook,
        private HttpDownloader $http,
    ) {}

    public function refreshIfDue(): ?ImportLogEntity
    {
        $last = $this->reader->latestCheck();
        if ($last !== null && substr($last, 0, 10) > gmdate('Y-m-d', time() - 7 * 86400)) {
            return null;
        }
        return $this->run();
    }

    public function run(?string $path = null): ImportLogEntity
    {
        $log = $this->logs->start(ImportLogEntity::ISTAT);
        $locked = false;
        try {
            $locked = $this->repository->acquireLock();
            if (!$locked) {
                throw new DomainException('Importazione comuni ISTAT già in corso.');
            }
            $log->fileName = mb_substr(basename($path ?? self::URL), 0, 255);
            $content = $path === null ? $this->http->request(self::URL, 'ISTAT', [CURLOPT_TIMEOUT => 45]) : $this->local($path);
            $log->fileSha256 = hash('sha256', $content);
            $towns = $this->workbook->read($content);
            $log->read = count($towns);
            $this->db->transaction(function () use ($towns, $log): void {
                $this->save($towns, $log);
                $this->logs->finish($log);
            });
        } catch (Throwable $error) {
            $log->fail($error instanceof DomainException ? $error->getMessage() : 'Errore interno durante l’importazione ISTAT.');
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

    private function local(string $path): string
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > 4194304) {
            throw new DomainException('File ISTAT non leggibile o superiore a 4 MiB.');
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new DomainException('Lettura del file ISTAT fallita.');
        }
        return $content;
    }

    /** @param array<array-key, MunicipalityEntity> $towns */
    private function save(array $towns, ImportLogEntity $log): void
    {
        $current = $this->reader->byActivity(true);
        $retired = $this->reader->byActivity(false);
        $removed = array_diff_key($current, $towns);
        if (count($removed) * 10 > count($current)) {
            throw new DomainException('Oltre il 10% dei codici ISTAT scomparirebbe. Verifica il file nazionale.');
        }
        $new = [];
        $changes = [];
        $id = (int) $log->id;
        foreach ($towns as $code => $town) {
            if (isset($retired[$code])) {
                $changes[$code] = new MunicipalityChange('returned', $retired[$code], $town);
                $log->returned++;
                $this->repository->update($town, $id);
            } elseif (!isset($current[$code])) {
                $changes[$code] = new MunicipalityChange('new', null, $town);
                $new[] = $town;
            } elseif ($current[$code] == $town) {
                $log->unchanged++;
            } else {
                $changes[$code] = new MunicipalityChange('changed', $current[$code], $town);
                $log->changed++;
                $this->repository->update($town, $id);
            }
        }
        foreach ($removed as $code => $town) {
            $changes[$code] = new MunicipalityChange('removed', $town, null);
        }
        $this->repository->insert($new, $id);
        $this->repository->retire(array_column($removed, 'code'), $id);
        $this->logs->saveMunicipalities($id, $changes);
        $log->new = count($new);
        $log->removed = count($removed);
        $log->status = $log->unchanged === $log->read && $removed === [] ? ImportLogEntity::SKIPPED : ImportLogEntity::IMPORTED;
        $log->message = sprintf(
            'Comuni ISTAT %d, nuovi %d, modificati %d, invariati %d, cessati %d, riattivati %d.',
            $log->read,
            $log->new,
            $log->changed,
            $log->unchanged,
            $log->removed,
            $log->returned,
        );
    }
}
