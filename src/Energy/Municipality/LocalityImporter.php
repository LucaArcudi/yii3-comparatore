<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\ImportLog\ImportLogRepository;
use App\Shared\Services\HttpDownloader;
use DomainException;
use Throwable;
use Yiisoft\Db\Connection\ConnectionInterface;

final readonly class LocalityImporter
{
    private const URL = 'https://www.istat.it/storage/cartografia/basi_territoriali/2021/LocalitaPuntuali_21.zip';

    public function __construct(
        private ConnectionInterface $db,
        private MunicipalityRepository $municipalities,
        private MunicipalityReader $towns,
        private LocalityRepository $localities,
        private ImportLogRepository $logs,
        private IstatLocalityReader $reader,
        private HttpDownloader $http,
    ) {}

    public function refreshIfDue(): ?ImportLogEntity
    {
        return $this->towns->localitiesDue() ? $this->run() : null;
    }

    public function run(?string $path = null): ImportLogEntity
    {
        $log = $this->logs->start(ImportLogEntity::LOCALITY);
        $log->fileName = mb_substr(basename($path ?? self::URL), 0, 255);
        $locked = false;
        try {
            $locked = $this->municipalities->acquireLock();
            if (!$locked) {
                throw new DomainException('Aggiornamento delle anagrafiche ISTAT già in corso.');
            }
            $active = $this->towns->activeCodes();
            if ($active === []) {
                throw new DomainException('Importa i comuni ISTAT prima delle località.');
            }
            $content = $path === null ? $this->download() : $this->local($path);
            $log->fileSha256 = hash('sha256', $content);
            $places = $this->reader->read($content);
            unset($content);
            $log->read = count($places);
            // Il censimento è precedente all'anagrafica corrente. Non indovinare il successore di un comune cessato.
            foreach ($places as $code => $place) {
                if (!isset($active[$place->municipalityCode])) {
                    unset($places[$code]);
                }
            }
            if (($log->read - count($places)) * 10 > $log->read) {
                throw new DomainException('Oltre il 10% delle località non corrisponde a comuni attivi. Verifica le anagrafiche ISTAT.');
            }
            $this->db->transaction(function () use ($places, $log): void {
                $this->save($places, $log);
                $this->logs->finish($log);
            });
        } catch (Throwable $error) {
            $log->fail($error instanceof DomainException ? $error->getMessage() : 'Errore interno durante l’importazione delle località ISTAT.');
            $this->logs->finish($log);
            if (!$error instanceof DomainException) {
                throw $error;
            }
        } finally {
            if ($locked) {
                $this->municipalities->releaseLock();
            }
        }
        return $log;
    }

    /** Il server ISTAT può interrompere il trasferimento. Riprendiamo solo la stessa versione del file. */
    private function download(): string
    {
        $file = tmpfile();
        if ($file === false) {
            throw new DomainException('Impossibile creare il file temporaneo ISTAT.');
        }
        try {
            $etag = '';
            $size = 0;
            $options = [
                CURLOPT_TIMEOUT => 180, CURLOPT_FAILONERROR => true,
                CURLOPT_MAXFILESIZE => IstatLocalityReader::MAX_BYTES,
                // Con CURLOPT_FILE cURL scrive direttamente nel file e ftell() può restare a zero.
                CURLOPT_WRITEFUNCTION => static fn(mixed $curl, string $chunk): int => (int) fwrite($file, $chunk),
                CURLOPT_HEADERFUNCTION => static function (mixed $curl, string $line) use (&$etag, &$size): int {
                    if (preg_match('/^ETag:\s*("[^"]+")/i', $line, $match)) {
                        $etag = $match[1];
                    } elseif (preg_match('/^Content-Length:\s*(\d+)/i', $line, $match)) {
                        $size = (int) $match[1];
                    }
                    return strlen($line);
                },
            ];
            $offset = 0;
            for ($attempt = 1; ; $attempt++) {
                try {
                    $this->http->request(self::URL, 'Località ISTAT', $options);
                    break;
                } catch (DomainException $error) {
                    $received = ftell($file);
                    if ($attempt >= 5 || $etag === '' || $received === false || $received <= $offset
                        || $received >= $size || $size > IstatLocalityReader::MAX_BYTES) {
                        throw $error;
                    }
                    $offset = $received;
                    unset($options[CURLOPT_HEADERFUNCTION]);
                    $options[CURLOPT_RESUME_FROM] = $offset;
                    $options[CURLOPT_HTTPHEADER] = ['If-Range: ' . $etag];
                    $options[CURLOPT_MAXFILESIZE] = $size - $offset;
                }
            }
            if (($size > 0 && ftell($file) !== $size) || !rewind($file) || ($content = stream_get_contents($file)) === false) {
                throw new DomainException('Download delle località ISTAT incompleto.');
            }
            return $content;
        } finally {
            fclose($file);
        }
    }

    private function local(string $path): string
    {
        if (!is_file($path) || !is_readable($path) || filesize($path) > IstatLocalityReader::MAX_BYTES) {
            throw new DomainException('File delle località ISTAT non leggibile o superiore a 32 MiB.');
        }
        $content = file_get_contents($path);
        if ($content === false) {
            throw new DomainException('Lettura del file ISTAT incompleta.');
        }
        return $content;
    }

    /** @param array<array-key, LocalityEntity> $places */
    private function save(array $places, ImportLogEntity $log): void
    {
        $current = $this->localities->names(true);
        $retired = $this->localities->names(false);
        $removed = array_diff_key($current, $places);
        if (count($removed) * 10 > count($current)) {
            throw new DomainException('Oltre il 10% delle località scomparirebbe. Verifica il file nazionale.');
        }
        $new = $changes = [];
        $id = (int) $log->id;
        foreach ($places as $code => $place) {
            if (isset($retired[$code])) {
                $changes[$code] = ['returned', $retired[$code], $place->name];
                $this->localities->update($place, $id);
                $log->returned++;
            } elseif (!isset($current[$code])) {
                $changes[$code] = ['new', null, $place->name];
                $new[] = $place;
            } elseif ($current[$code] !== $place->name) {
                $changes[$code] = ['changed', $current[$code], $place->name];
                $this->localities->update($place, $id);
                $log->changed++;
            } else {
                $log->unchanged++;
            }
        }
        foreach ($removed as $code => $name) {
            $changes[$code] = ['removed', $name, null];
        }
        $this->localities->insert($new, $id);
        $this->localities->retire(array_map('strval', array_keys($removed)), $id);
        $this->logs->saveLocalities($id, $changes);
        $log->new = count($new);
        $log->removed = count($removed);
        $log->status = $changes === [] ? ImportLogEntity::SKIPPED : ImportLogEntity::IMPORTED;
        $log->message = sprintf(
            'Località abitate ISTAT %d, nuove %d, modificate %d, invariate %d, cessate %d, riattivate %d. Senza comune attivo %d.',
            $log->read,
            $log->new,
            $log->changed,
            $log->unchanged,
            $log->removed,
            $log->returned,
            $log->read - count($places),
        );
    }
}
