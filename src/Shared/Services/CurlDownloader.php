<?php

declare(strict_types=1);

namespace App\Shared\Services;

use DomainException;

final class CurlDownloader implements HttpDownloader
{
    /** @param array<int, mixed> $options */
    public function request(string $url, string $source, array $options = []): string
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
            throw new DomainException("$source non disponibile (HTTP $status, cURL " . curl_errno($curl) . ').');
        }

        return is_string($response) ? $response : '';
    }
}
