<?php

declare(strict_types=1);

namespace App\Tests\Support\Data;

use App\Shared\Services\HttpDownloader;
use Phar;
use PharData;
use RuntimeException;

final class IstatDownloads implements HttpDownloader
{
    public int $downloads = 0;
    public string $content = '';

    public function request(string $url, string $source, array $options = []): string
    {
        if (str_ends_with($url, '/it/open-data.page')) {
            return '<a href="/PO_Offerte_E_MLIBERO_20261218.xml">Catalogo</a>';
        }
        if ($url !== 'https://www.istat.it/storage/codici-unita-amministrative/Elenco-comuni-italiani.xlsx') {
            throw new RuntimeException("URL inatteso $url");
        }
        $this->downloads++;
        return $this->content;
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
