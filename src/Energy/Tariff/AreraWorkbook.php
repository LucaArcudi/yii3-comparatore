<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use DomainException;
use PharData;
use SimpleXMLElement;
use Throwable;

/** Legge le sole quote in €/kWh dai fogli trimestrali della maggior tutela. */
final class AreraWorkbook
{
    private const QUARTERS = [
        ['gen-mar', 'gennaio - marzo'],
        ['apr-giu', 'aprile - giugno'],
        ['lug-set', 'luglio - settembre'],
        ['ott-dic', 'ottobre - dicembre'],
    ];

    /** @var array<string, array{pd:BigDecimal, ppe:BigDecimal}> */
    private array $prices = [];

    /**
     * @param list<string> $strings
     * @param array<string, string> $sheets XML per nome del foglio
     */
    private function __construct(private readonly array $strings, private readonly array $sheets) {}

    public static function read(string $content): self
    {
        if (!str_starts_with($content, "PK\x03\x04") || strlen($content) > 4194304) {
            throw new DomainException('File XLSX ARERA non valido.');
        }
        // PharData richiede un nome con estensione. Nessuna voce dello ZIP viene estratta su disco.
        $path = tempnam(sys_get_temp_dir(), 'arera.xlsx.');
        if ($path === false) {
            throw new DomainException('Impossibile creare il file temporaneo ARERA.');
        }
        try {
            if (file_put_contents($path, $content) !== strlen($content)) {
                throw new DomainException('Scrittura del file ARERA incompleta.');
            }
            $zip = new PharData($path);
            $strings = [];
            /** @var SimpleXMLElement $item */
            foreach (self::xml(self::entry($zip, 'sharedStrings.xml'))->si ?? [] as $item) {
                $strings[] = trim((string) $item->t);
            }
            return new self($strings, self::sheets($zip));
        } catch (DomainException $error) {
            throw $error;
        } catch (Throwable $error) {
            throw new DomainException('Archivio XLSX ARERA illeggibile.', previous: $error);
        } finally {
            unlink($path);
        }
    }

    /** @return array{pd:BigDecimal, ppe:BigDecimal} */
    public function pricesFor(string $date): array
    {
        if (!preg_match('/^([1-9]\d{3})-(\d{2})-(\d{2})$/D', $date, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            throw new DomainException('Data di riferimento ARERA non valida.');
        }
        $year = $parts[1];
        [$period, $title] = self::QUARTERS[intdiv((int) $parts[2] - 1, 3)];
        $name = "$period $year";
        if (!isset($this->sheets[$name])) {
            throw new DomainException("Trimestre ARERA $name non disponibile.");
        }
        return $this->prices[$name] ??= $this->readPrices(self::xml($this->sheets[$name]), "$title $year");
    }

    /** @return array<string,string> */
    private static function sheets(PharData $zip): array
    {
        $targets = [];
        /** @var SimpleXMLElement $link */
        foreach (self::xml(self::entry($zip, '_rels/workbook.xml.rels'))->Relationship ?? [] as $link) {
            if (preg_match('~^worksheets/sheet[0-9]+\.xml$~D', (string) $link['Target'])) {
                $id = (string) $link['Id'];
                if ($id === '' || isset($targets[$id])) {
                    throw new DomainException('Riferimento al foglio ARERA assente o duplicato.');
                }
                $targets[$id] = (string) $link['Target'];
            }
        }
        $sheets = [];
        /** @var SimpleXMLElement $sheet */
        foreach (self::xml(self::entry($zip, 'workbook.xml'))->sheets?->sheet ?? [] as $sheet) {
            $name = strtolower(trim((string) $sheet['name']));
            $id = (string) ($sheet->attributes('r', true)['id'] ?? '');
            if (isset($sheets[$name]) || !isset($targets[$id]) || count($sheets) >= 80) {
                throw new DomainException('Elenco dei fogli ARERA incompleto o ambiguo.');
            }
            $sheets[$name] = self::entry($zip, $targets[$id]);
        }
        return $sheets;
    }

    /** @return array{pd:BigDecimal, ppe:BigDecimal} */
    private function readPrices(SimpleXMLElement $sheet, string $title): array
    {
        $titleFound = false;
        $pairs = [];
        $columns = null;
        /** @var SimpleXMLElement $row */
        foreach ($sheet->sheetData?->row ?? [] as $row) {
            $cells = $this->cells($row);
            if (strtolower($cells['B'] ?? '') === $title) {
                $titleFound = true;
            }
            $pd = array_keys($cells, 'PD', true);
            $ppe = array_keys($cells, 'PPE', true);
            if ($pd !== [] || $ppe !== []) {
                if (count($pd) !== 1 || count($ppe) !== 1 || $columns !== null) {
                    throw new DomainException("Colonne PD e PPE ambigue nel foglio ARERA $title.");
                }
                $columns = ['pd' => $pd[0], 'ppe' => $ppe[0]];
            }
            if (($cells['B'] ?? '') === 'Quota energia (euro/kWh)' && $columns !== null) {
                $pairs[] = [
                    'pd' => self::price($cells[$columns['pd']] ?? ''),
                    'ppe' => self::price($cells[$columns['ppe']] ?? ''),
                ];
                $columns = null;
            }
        }
        // Le due tabelle (residenti e non residenti) devono dare gli stessi prezzi.
        if (!$titleFound || count($pairs) !== 2 || $columns !== null
            || !$pairs[0]['pd']->isEqualTo($pairs[1]['pd']) || !$pairs[0]['ppe']->isEqualTo($pairs[1]['ppe'])) {
            throw new DomainException("Trimestre o prezzi incoerenti nel foglio ARERA $title.");
        }
        return $pairs[0];
    }

    /** @return array<string, string> */
    private function cells(SimpleXMLElement $row): array
    {
        $cells = [];
        /** @var SimpleXMLElement $cell */
        foreach ($row->c ?? [] as $cell) {
            if (!preg_match('/^([A-Z]+)[0-9]+$/D', (string) $cell['r'], $match) || isset($cells[$match[1]])) {
                throw new DomainException('Cella ARERA non riconosciuta o duplicata.');
            }
            $value = (string) $cell->v;
            $cells[$match[1]] = match ((string) $cell['t']) {
                's' => ctype_digit($value) ? ($this->strings[(int) $value] ?? '') : '',
                '', 'n' => $value,
                default => '',
            };
        }
        return $cells;
    }

    private static function price(string $value): BigDecimal
    {
        if (!preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,24})?(?:[Ee][+-]?[0-9]{1,2})?$/D', $value)) {
            throw new DomainException('Prezzo PD o PPE ARERA non numerico.');
        }
        // Excel memorizza anche 0,01773 come 1.7730000000000003E-2. La tabella usa DECIMAL(24,12).
        $price = BigDecimal::of($value)->toScale(12, RoundingMode::HalfUp)->strippedOfTrailingZeros();
        if ($price->abs()->isGreaterThanOrEqualTo('1000000000000')) {
            throw new DomainException('Prezzo ARERA fuori intervallo.');
        }
        return $price;
    }

    private static function entry(PharData $zip, string $path): string
    {
        $key = 'xl/' . $path;
        if (!isset($zip[$key]) || $zip[$key]->getSize() > 262144) {
            throw new DomainException('File XML mancante o troppo grande nel foglio ARERA.');
        }
        return $zip[$key]->getContent();
    }

    private static function xml(string $content): SimpleXMLElement
    {
        if (stripos($content, '<!DOCTYPE') !== false) {
            throw new DomainException('Documento XML ARERA non consentito.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($content, options: LIBXML_NONET);
            if ($xml === false) {
                throw new DomainException('Documento XML ARERA non valido.');
            }
            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
}
