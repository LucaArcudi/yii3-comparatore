<?php

declare(strict_types=1);

namespace App\Tests\Support\Data;

use App\Shared\Services\HttpDownloader;
use DomainException;

final class CatalogDownloads implements HttpDownloader
{
    /** @var list<string> */
    public array $urls = [];

    /** @param array<string,string> $files */
    public function __construct(public array $files = []) {}

    public function request(string $url, string $source, array $options = []): string
    {
        $this->urls[] = $url;
        if (isset($options[CURLOPT_POSTFIELDS])) {
            $links = '';
            foreach (array_keys($this->files) as $date) {
                $links .= '<a href="/offerteML/PO_Offerte_E_MLIBERO_' . $date . '.xml">XML</a>';
            }
            return $links;
        }
        if (isset($options[CURLOPT_FILE])) {
            if (!preg_match('/_(\d{8})\.xml$/D', $url, $match) || !isset($this->files[$match[1]])) {
                throw new DomainException('XML non disponibile.');
            }
            fwrite($options[CURLOPT_FILE], $this->files[$match[1]]);
        }
        return '';
    }
}
