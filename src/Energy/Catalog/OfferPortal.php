<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use DateTimeImmutable;
use DomainException;
use Throwable;

final class OfferPortal
{
    private const BASE_URL = 'https://www.ilportaleofferte.it/portaleOfferte';
    private const PAGE = self::BASE_URL . '/it/open-data.page';
    private const DIRECTORY = self::BASE_URL . '/resources/opendata/csv/offerteML/';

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

        // Il form dell'archivio restituisce anche i link della pagina principale.
        $archive = $this->request(self::PAGE, [
            CURLOPT_POSTFIELDS => http_build_query([
                'tipologia' => 'ML',
                'tipoOfferta' => 'elettrico',
                'periodoRiferimento' => 'intervalloTemporale',
                'dateDa' => $last->format('d/m/Y'),
                'dateA' => (new DateTimeImmutable($latest->editionDate))->format('d/m/Y'),
            ]),
        ]);
        $editions = $this->editions($archive);
        if (!isset($editions[$lastDate], $editions[$latest->editionDate])) {
            throw new DomainException('Archivio incompleto. Verificare le edizioni intermedie.');
        }

        return array_values(array_filter(
            $editions,
            static fn(CatalogInput $input): bool => $input->editionDate > $lastDate && $input->editionDate <= $latest->editionDate,
        ));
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

        $month = str_replace('-', '_', substr($input->editionDate, 0, 7));
        $url = self::DIRECTORY . $month . '/' . $input->fileName;
        try {
            $file = fopen($path, 'wb');
            if ($file === false) {
                throw new DomainException('Impossibile scrivere il catalogo.');
            }
            try {
                $this->request($url, [CURLOPT_FILE => $file, CURLOPT_MAXFILESIZE => 128 * 1024 * 1024]);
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
        $curl = curl_init($url);
        if ($curl === false) {
            throw new DomainException('Impossibile inizializzare il download.');
        }
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true] + $options + [
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 180,
            CURLOPT_MAXFILESIZE => 4194304,
        ]);
        $response = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($response === false || $status !== 200) {
            throw new DomainException("Portale Offerte non disponibile (HTTP $status, cURL " . curl_errno($curl) . ').');
        }

        return is_string($response) ? $response : '';
    }
}
