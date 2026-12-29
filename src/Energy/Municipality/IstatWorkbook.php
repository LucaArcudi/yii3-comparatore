<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use DomainException;
use PharData;
use SimpleXMLElement;
use Throwable;
use XMLReader;

/** Primo foglio dell'elenco nazionale. I codici sono stringhe, inclusi gli zeri iniziali. */
final class IstatWorkbook
{
    private const HEADERS = [
        'A' => 'Codice Regione',
        'C' => 'Codice Provincia (Storico)',
        'E' => 'Codice Comune formato alfanumerico',
        'F' => 'Denominazione (Italiana e straniera)',
        'K' => 'Denominazione Regione',
        'L' => 'Denominazione dell\'Unità territoriale sovracomunale',
        'O' => 'Sigla automobilistica',
    ];

    /** @return array<array-key, MunicipalityEntity> */
    public function read(string $content): array
    {
        if (!str_starts_with($content, "PK\x03\x04") || strlen($content) > 4194304) {
            throw new DomainException('File XLSX ISTAT non valido o superiore a 4 MiB.');
        }
        $path = tempnam(sys_get_temp_dir(), 'istat.xlsx.');
        if ($path === false) {
            throw new DomainException('Impossibile creare il file temporaneo ISTAT.');
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            if (file_put_contents($path, $content) !== strlen($content)) {
                throw new DomainException('Scrittura del file ISTAT incompleta.');
            }
            $zip = new PharData($path);
            $shared = new SimpleXMLElement($this->entry($zip, 'xl/sharedStrings.xml', 2097152), LIBXML_NONET);
            $strings = [];
            /** @var SimpleXMLElement $item */
            foreach ($shared->si ?? [] as $item) {
                $text = (string) $item->t;
                // Alcune denominazioni bilingui sono divise in più frammenti formattati.
                /** @var SimpleXMLElement $run */
                foreach ($item->r ?? [] as $run) {
                    $text .= (string) $run->t;
                }
                $strings[] = trim($text);
            }
            return $this->towns($this->entry($zip, 'xl/worksheets/sheet1.xml', 16777216), $strings);
        } catch (DomainException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new DomainException('Archivio XLSX ISTAT illeggibile.', previous: $error);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            unlink($path);
        }
    }

    private function entry(PharData $zip, string $key, int $limit): string
    {
        if (!isset($zip[$key]) || $zip[$key]->getSize() > $limit) {
            throw new DomainException('File XML ISTAT mancante o troppo grande.');
        }
        $content = $zip[$key]->getContent();
        if (stripos($content, '<!DOCTYPE') !== false) {
            throw new DomainException('Documento XML ISTAT non consentito.');
        }
        return $content;
    }

    /**
     * @param list<string> $strings
     * @return array<array-key, MunicipalityEntity>
     */
    private function towns(string $sheet, array $strings): array
    {
        $reader = new XMLReader();
        $reader->XML($sheet, null, LIBXML_NONET);
        $towns = $regions = [];
        $lastRow = $number = 0;
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT) {
                continue;
            }
            if ($reader->localName === 'dimension' && preg_match('/^A1:[A-Z]+(\d+)$/D', (string) $reader->getAttribute('ref'), $match)) {
                $lastRow = (int) $match[1];
            }
            if ($reader->localName !== 'row') {
                continue;
            }
            $row = new SimpleXMLElement($reader->readOuterXml(), LIBXML_NONET);
            if ((int) $row['r'] !== ++$number || $number > 10001) {
                throw new DomainException('Sequenza delle righe ISTAT non valida.');
            }
            $cells = $this->cells($row, $strings);
            if ($number === 1) {
                foreach (self::HEADERS as $key => $title) {
                    if (!str_starts_with($cells[$key], $title)) {
                        throw new DomainException('Intestazione del file ISTAT non riconosciuta.');
                    }
                }
                continue;
            }
            $code = $cells['E'];
            // La colonna B contiene l'unità sovracomunale (es. 248), C la provincia usata nel codice comune (048).
            if (!preg_match('/^\d{6}$/D', $code) || isset($towns[$code]) || $cells['C'] !== substr($code, 0, 3)
                || !preg_match('/^(0[1-9]|1\d|20)$/D', $cells['A']) || !preg_match('/^[A-Z]{2}$/D', $cells['O'])) {
                throw new DomainException("Codici ISTAT non validi o duplicati alla riga $number.");
            }
            $regions[$cells['A']] = true;
            $towns[$code] = new MunicipalityEntity($code, $cells['F'], $cells['C'], $cells['L'], $cells['O'], $cells['A'], $cells['K']);
        }
        if (libxml_get_last_error() !== false || $number !== $lastRow || count($towns) < 7000 || count($regions) !== 20) {
            throw new DomainException('Elenco nazionale ISTAT incompleto.');
        }

        return $towns;
    }

    /**
     * @param list<string> $strings
     * @return array<string,string>
     */
    private function cells(SimpleXMLElement $row, array $strings): array
    {
        $cells = [];
        /** @var SimpleXMLElement $cell */
        foreach ($row->c ?? [] as $cell) {
            if (!preg_match('/^([ACEFKLO])\d+$/D', (string) $cell['r'], $match)) {
                continue;
            }
            $value = (string) $cell->v;
            if (isset($cells[$match[1]]) || (string) $cell['t'] !== 's' || !ctype_digit($value)
                || ($strings[(int) $value] ?? '') === '' || isset($cell->f)) {
                throw new DomainException('Cella ISTAT mancante, duplicata o non testuale.');
            }
            $cells[$match[1]] = $strings[(int) $value];
        }
        if (array_diff_key(self::HEADERS, $cells) !== []) {
            throw new DomainException('Riga ISTAT incompleta.');
        }

        return $cells;
    }
}
