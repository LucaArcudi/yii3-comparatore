<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use DomainException;
use PharData;
use PharFileInfo;
use RecursiveIteratorIterator;
use Throwable;

/** Basi territoriali 2021. Nel file nazionale il CSV è tabulato e codificato Windows-1252. */
final class IstatLocalityReader
{
    public const MAX_BYTES = 33554432;
    private const MAX_CSV_BYTES = 12582912;
    private const HEADER = ['COD_REG', 'COD_UTS', 'PRO_COM', 'LOC_ID', 'LOC', 'TIPO_LOC', 'NOME'];

    /** @return array<array-key, LocalityEntity> */
    public function read(string $content): array
    {
        if (strlen($content) > self::MAX_BYTES) {
            throw new DomainException('Archivio località ISTAT superiore a 32 MiB.');
        }
        $csv = str_starts_with($content, "PK\x03\x04") ? $this->extract($content) : $content;
        if (strlen($csv) > self::MAX_CSV_BYTES) {
            throw new DomainException('CSV delle località ISTAT superiore a 12 MiB.');
        }
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
            if ($csv === false) {
                throw new DomainException('Codifica del file delle località ISTAT non riconosciuta.');
            }
        }
        $rows = explode("\n", rtrim($csv, "\r\n"));
        $header = explode("\t", rtrim(array_shift($rows), "\r"));
        if (array_slice($header, 0, 7) !== self::HEADER || count($rows) > 100000) {
            throw new DomainException('Formato del file delle località ISTAT non riconosciuto.');
        }

        $places = $regions = $municipalities = [];
        foreach ($rows as $index => $line) {
            $fields = explode("\t", rtrim($line, "\r"));
            if (count($fields) !== count($header)) {
                throw new DomainException('Riga incompleta nel file delle località ISTAT.');
            }
            [$region, , $town, $id, $local, $type, $name] = $fields;
            $name = trim($name);
            $code = str_pad($id, 11, '0', STR_PAD_LEFT);
            if (!preg_match('/^([1-9]|1\d|20)$/D', $region) || !preg_match('/^\d{4,6}$/D', $town)
                || !preg_match('/^[1-4]\d{4}$/D', $local) || $local[0] !== $type || $id !== $town . $local
                || $name === '' || mb_strlen($name) > 150 || isset($places[$code])) {
                throw new DomainException('Località ISTAT non valida o duplicata alla riga ' . ($index + 2) . '.');
            }
            // Solo centri e nuclei abitati. Escludiamo le aree produttive e le case sparse.
            if (!in_array($type, ['1', '2'], true) || mb_strtolower($name) === 'case sparse') {
                continue;
            }
            $regions[$region] = true;
            $municipalities[$town] = true;
            $places[$code] = new LocalityEntity($code, str_pad($town, 6, '0', STR_PAD_LEFT), $name);
        }
        if (count($regions) !== 20 || count($municipalities) < 7000) {
            throw new DomainException('Elenco nazionale delle località ISTAT incompleto.');
        }
        return $places;
    }

    private function extract(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'istat.zip.');
        if ($path === false) {
            throw new DomainException('Impossibile creare il file temporaneo ISTAT.');
        }
        try {
            // PharData rifiuta la à in CP437 (0x85) nel nome della cartella ufficiale.
            // Nella copia temporanea manteniamo la stessa lunghezza dei percorsi ZIP.
            $content = str_replace("Localit\x85Puntuali_21/", 'LocalitaPuntuali_21/', $content);
            if (file_put_contents($path, $content) !== strlen($content)) {
                throw new DomainException('Scrittura del file ISTAT incompleta.');
            }
            $zip = new PharData($path);
            /** @var PharFileInfo $entry */
            foreach (new RecursiveIteratorIterator($zip) as $entry) {
                if ($entry->getFilename() === 'Localita_2021_Point.csv' && $entry->getSize() <= self::MAX_CSV_BYTES) {
                    return $entry->getContent();
                }
            }
            throw new DomainException('CSV delle località ISTAT assente o troppo grande.');
        } catch (DomainException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new DomainException('Archivio delle località ISTAT illeggibile.', previous: $error);
        } finally {
            unlink($path);
        }
    }
}
