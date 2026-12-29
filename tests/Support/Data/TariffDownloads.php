<?php

declare(strict_types=1);

namespace App\Tests\Support\Data;

use App\Shared\Services\HttpDownloader;
use Phar;
use PharData;
use RuntimeException;

/** Sorgenti locali per provare il cron, senza dipendere dalle pubblicazioni in rete. */
final class TariffDownloads implements HttpDownloader
{
    public const PAGE = 'https://www.arera.it/consumatori/valori-della-materia-energia-per-il-servizio-di-maggior-tutela';
    public const FILE = '/fileadmin/area_operatori/prezzi_e_tariffe/E2027-smt.xlsx';

    public string $html = '<a href="' . self::FILE . '">Prezzi</a>';
    public string $xlsx = '';
    public string $csv;
    public array $requests = [];

    public function __construct()
    {
        $this->csv = (string) file_get_contents(__DIR__ . '/PO_Parametri_Mercato_Libero_E_20261225.csv');
    }

    public function request(string $url, string $source, array $options = []): string
    {
        $this->requests[] = $url;
        if ($url === self::PAGE) {
            return $this->html;
        }
        if ($url === 'https://www.arera.it' . self::FILE) {
            return $this->xlsx;
        }
        if (str_starts_with($url, 'https://www.ilportaleofferte.it/portaleOfferte/resources/opendata/csv/parametriML/')) {
            return $this->csv;
        }
        throw new RuntimeException("URL inatteso $url");
    }

    /** @param array<string,array{0:string,1:string,2:string,3?:string}> $sheets Nome, titolo, PD, PPE e PPE non residenti opzionale. */
    public static function workbook(array $sheets): string
    {
        $path = sys_get_temp_dir() . '/rates-' . bin2hex(random_bytes(8)) . '.zip';
        try {
            $zip = new PharData($path, format: Phar::ZIP);
            $strings = ['PD', 'PPE', 'Quota energia (euro/kWh)'];
            $tabs = $links = '';
            $id = 10;
            foreach ($sheets as $name => $data) {
                [$title, $pd, $ppe] = $data;
                $strings[] = $title;
                $titleId = array_key_last($strings);
                $tabs .= '<sheet name="' . $name . '" r:id="rId' . $id . '"/>';
                $target = 'worksheets/sheet' . $id . '.xml';
                $links .= '<Relationship Id="rId' . $id . '" Target="' . $target . '"/>';
                $rows = '<row><c r="B6" t="s"><v>' . $titleId . '</v></c></row>';
                foreach ([17 => $ppe, 26 => $data[3] ?? $ppe] as $i => $value) {
                    $n = $i + 3;
                    $rows .= '<row><c r="F' . $i . '" t="s"><v>0</v></c><c r="I' . $i . '" t="s"><v>1</v></c></row>'
                        . '<row><c r="B' . $n . '" t="s"><v>2</v></c><c r="F' . $n . '"><v>' . $pd . '</v></c>'
                        . '<c r="I' . $n . '"><v>' . $value . '</v></c></row>';
                }
                $zip['xl/' . $target] = '<worksheet><sheetData>' . $rows . '</sheetData></worksheet>';
                $id++;
            }
            $zip['xl/sharedStrings.xml'] = '<sst><si><t>' . implode('</t></si><si><t>', $strings) . '</t></si></sst>';
            $zip['xl/workbook.xml'] = '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $tabs . '</sheets></workbook>';
            $zip['xl/_rels/workbook.xml.rels'] = '<Relationships>' . $links . '</Relationships>';
            unset($zip);
            return (string) file_get_contents($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
