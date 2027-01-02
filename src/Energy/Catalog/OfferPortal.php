<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use App\Shared\Services\CurlDownloader;
use App\Shared\Services\HttpDownloader;
use DateTimeImmutable;
use DomainException;
use Throwable;

final class OfferPortal
{
    private const BASE_URL = 'https://www.ilportaleofferte.it/portaleOfferte';
    private const PAGE = self::BASE_URL . '/it/open-data.page';
    private const DIRECTORY = self::BASE_URL . '/resources/opendata/csv/offerteML/';

    public function __construct(private readonly HttpDownloader $http = new CurlDownloader()) {}

    public function tariffs(string $editionDate): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $editionDate);
        if ($date === false || $date->format('Y-m-d') !== $editionDate) {
            throw new DomainException('Data dei parametri non valida.');
        }
        return $this->request(self::BASE_URL . '/resources/opendata/csv/parametriML/'
            . $date->format('Y_n') . '/PO_Parametri_Mercato_Libero_E_' . $date->format('Ymd') . '.csv');
    }

    /** @return array{string, string} Nome del file e contenuto del CSV degli indici. */
    public function historicalPrices(): array
    {
        $file = $this->historicalPricesFile($this->request(self::PAGE));

        return [$file, $this->request(self::BASE_URL . '/resources/cms/documents/' . $file)];
    }

    public function historicalPricesFile(string $html): string
    {
        // Il nome del CSV cambia a ogni pubblicazione. Il download resta sul dominio del portale.
        preg_match_all('~<a\b([^>]*)>(.*?)</a>~is', $html, $links, PREG_SET_ORDER);
        $files = [];
        foreach ($links as $link) {
            $label = trim(strip_tags($link[2]));
            if (preg_match('~^Prezzi\s+storici\s*\(csv\)$~iD', $label)
                && preg_match('~\bhref\s*=\s*["\'](?:https://www\.ilportaleofferte\.it)?/portaleOfferte/resources/cms/documents/([a-z0-9_-]+\.csv)["\']~i', $link[1], $match)) {
                $files[$match[1]] = true;
            }
        }
        if (count($files) !== 1) {
            throw new DomainException('Link al CSV dei prezzi storici assente o ambiguo sul Portale Offerte.');
        }

        return array_key_first($files);
    }

    /** @return list<CatalogInput> */
    public function pending(?string $lastDate): array
    {
        $page = $this->request(self::PAGE);
        $editions = $this->editions($page);
        $latest = $editions[array_key_last($editions)];
        if ($lastDate === null) {
            return [$latest];
        }
        if ($lastDate === $latest->editionDate) {
            return [];
        }
        if ($lastDate > $latest->editionDate) {
            throw new DomainException("Il portale riporta una data precedente all'ultimo import.");
        }

        $last = new DateTimeImmutable($lastDate);
        if ($last->modify('+1 day')->format('Y-m-d') === $latest->editionDate) {
            return [$latest];
        }

        $editions = $this->archive($lastDate, $latest->editionDate);
        unset($editions[$lastDate]);

        return array_values($editions);
    }

    /** @return array<string,CatalogInput> Solo le edizioni pubblicate, estremi inclusi. */
    public function archive(string $from, string $to): array
    {
        // Il form dell'archivio restituisce anche i link della pagina principale.
        $archive = $this->request(self::PAGE, [
            CURLOPT_POSTFIELDS => http_build_query([
                'tipologia' => 'ML',
                'tipoOfferta' => 'elettrico',
                'periodoRiferimento' => 'intervalloTemporale',
                'dateDa' => (new DateTimeImmutable($from))->format('d/m/Y'),
                'dateA' => (new DateTimeImmutable($to))->format('d/m/Y'),
            ]),
            CURLOPT_MAXFILESIZE => 16 * 1024 * 1024,
        ]);
        $editions = $this->editions($archive);
        if (!isset($editions[$from], $editions[$to])) {
            throw new DomainException('Archivio incompleto. Verificare le edizioni intermedie.');
        }

        return array_filter(
            $editions,
            static fn(CatalogInput $input): bool => $input->editionDate >= $from && $input->editionDate <= $to,
        );
    }

    /** @return non-empty-array<string, CatalogInput> */
    public function editions(string $html): array
    {
        preg_match_all('~href=["\'][^"\']*/(PO_Offerte_E_MLIBERO_\d{8}\.xml)["\']~i', $html, $matches);
        $editions = [];
        foreach ($matches[1] as $fileName) {
            $input = CatalogInput::fromFile($fileName);
            $editions[$input->editionDate] = $input;
        }
        if ($editions === []) {
            throw new DomainException('Nessuna edizione elettrica del mercato libero trovata sul portale.');
        }
        ksort($editions);

        return $editions;
    }

    public function download(CatalogInput $input): string
    {
        $path = tempnam(sys_get_temp_dir(), 'energy-');
        if ($path === false) {
            throw new DomainException('Impossibile creare il file temporaneo.');
        }

        // Il portale usa 2027_1 nella directory e 20270101 nel nome del file.
        $month = (new DateTimeImmutable($input->editionDate))->format('Y_n');
        $url = self::DIRECTORY . $month . '/' . $input->fileName;
        try {
            $file = fopen($path, 'wb');
            if ($file === false) {
                throw new DomainException('Impossibile scrivere il catalogo.');
            }
            try {
                $this->request($url, [
                    CURLOPT_FILE => $file,
                    CURLOPT_MAXFILESIZE => 128 * 1024 * 1024,
                    CURLOPT_TIMEOUT => 480,
                ]);
            } finally {
                fclose($file);
            }

            return $path;
        } catch (Throwable $error) {
            unlink($path);
            throw $error;
        }
    }

    /** @param array<int, mixed> $options */
    private function request(string $url, array $options = []): string
    {
        return $this->http->request($url, 'Portale Offerte', $options);
    }
}
