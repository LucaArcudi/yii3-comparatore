<?php

declare(strict_types=1);

namespace App\Tests\Support\Data;

use App\Shared\Services\HttpDownloader;
use DomainException;
use Phar;
use PharData;
use RuntimeException;

final class IstatDownloads implements HttpDownloader
{
    public int $downloads = 0;
    public int $localityDownloads = 0;
    public string $content = '';
    public string $localities = '';
    public bool $interruptLocalities = false;

    public function request(string $url, string $source, array $options = []): string
    {
        if (str_ends_with($url, '/it/open-data.page')) {
            return '<a href="/PO_Offerte_E_MLIBERO_20261218.xml">Catalogo</a>';
        }
        if (str_ends_with($url, '/2021/LocalitaPuntuali_21.zip')) {
            $this->localityDownloads++;
            $offset = $options[CURLOPT_RESUME_FROM] ?? 0;
            if ($offset === 0) {
                $options[CURLOPT_HEADERFUNCTION](null, "ETag: \"istat-21\"\r\n");
                $options[CURLOPT_HEADERFUNCTION](null, 'Content-Length: ' . strlen($this->localities) . "\r\n");
            } elseif ($offset !== 2048 || $options[CURLOPT_HTTPHEADER] !== ['If-Range: "istat-21"']) {
                throw new RuntimeException('Ripresa del download ISTAT errata.');
            }
            if ($this->interruptLocalities && $offset === 0) {
                $options[CURLOPT_WRITEFUNCTION](null, substr($this->localities, 0, 2048));
                throw new DomainException('Trasferimento interrotto.');
            }
            $options[CURLOPT_WRITEFUNCTION](null, substr($this->localities, $offset));
            return '';
        }
        if ($url !== 'https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.xlsx') {
            throw new RuntimeException("URL inatteso $url");
        }
        $this->downloads++;
        return $this->content;
    }

    public static function localityCsv(string $first = 'Borgo Alto', string $last = '20001'): string
    {
        $csv = "COD_REG\tCOD_UTS\tPRO_COM\tLOC_ID\tLOC\tTIPO_LOC\tNOME\tCENTRO_CL\r\n";
        for ($i = 1; $i <= 7001; $i++) {
            $code = $i + 1000;
            $place = $i === 7001 ? $last : '20001';
            $name = $i === 1 ? $first : 'Borgo ' . $code;
            $csv .= implode("\t", [1 + ($i - 1) % 20, 201, $code, $code . $place, $place, 2, $name, 0]) . "\r\n";
        }
        return $csv . "1\t201\t1001\t100130001\t30001\t3\tOfficina\t0\r\n"
            . "1\t201\t1001\t100140000\t40000\t4\tCase sparse\t0\r\n"
            . "1\t201\t9000\t900010001\t10001\t1\tComune cessato\t0\r\n";
    }

    public static function localityZip(): string
    {
        $path = sys_get_temp_dir() . '/istat-' . bin2hex(random_bytes(8)) . '.zip';
        try {
            $zip = new PharData($path, format: Phar::ZIP);
            $zip['LocalitaPuntuali_21/Localita_2021_Point.csv'] = self::localityCsv("Localit\xe0 Alta");
            unset($zip);
            return str_replace('LocalitaPuntuali_21/', "Localit\x85Puntuali_21/", (string) file_get_contents($path));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /** Esercita anche i controlli sulla copertura nazionale e le celle multilingue. */
    public static function workbook(string $first = 'Agliè', string $last = '008001', int $count = 7001): string
    {
        $path = sys_get_temp_dir() . '/istat-' . bin2hex(random_bytes(8)) . '.zip';
        try {
            $zip = new PharData($path, format: Phar::ZIP);
            $strings = [];
            $rows = self::row(1, [
                'Codice Regione', 'Codice Provincia (Storico)(1)', 'Codice Comune formato alfanumerico',
                'Denominazione (Italiana e straniera)', 'Denominazione Regione',
                "Denominazione dell'Unità territoriale sovracomunale", 'Sigla automobilistica',
            ], $strings);
            for ($n = 1; $n <= $count; $n++) {
                $code = $n === $count ? $last : sprintf('%06d', $n + 1000);
                $rows .= self::row($n + 1, [
                    sprintf('%02d', 1 + ($n - 1) % 20), substr($code, 0, 3), $code, $n === 1 ? $first : 'Comune',
                    'Regione', 'Torino', 'TO',
                ], $strings);
            }
            $zip['xl/sharedStrings.xml'] = str_replace(
                '<si><t>Regione</t></si>',
                '<si><r><t>Reg</t></r><r><t>ione</t></r></si>',
                '<sst><si><t>' . implode('</t></si><si><t>', array_keys($strings)) . '</t></si></sst>',
            );
            $zip['xl/worksheets/sheet1.xml'] = '<worksheet><dimension ref="A1:AA' . ($count + 1) . '"/>'
                . '<sheetData>' . $rows . '</sheetData></worksheet>';
            unset($zip);
            return (string) file_get_contents($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private static function row(int $number, array $values, array &$strings): string
    {
        $cells = '';
        foreach (array_combine(['A', 'C', 'E', 'F', 'K', 'L', 'O'], $values) as $key => $value) {
            $strings[$value] ??= count($strings);
            $cells .= '<c r="' . $key . $number . '" t="s"><v>' . $strings[$value] . '</v></c>';
        }
        return '<row r="' . $number . '">' . $cells . '</row>';
    }
}
