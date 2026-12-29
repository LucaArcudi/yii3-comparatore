<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use App\Shared\Services\HttpDownloader;
use Brick\Math\BigDecimal;
use DomainException;

/** Una sola pubblicazione ARERA per esecuzione, anche se mancano più edizioni. */
final class AreraTariffs
{
    private const BASE = 'https://www.arera.it';
    private const PAGE = self::BASE . '/consumatori/valori-della-materia-energia-per-il-servizio-di-maggior-tutela';
    private const DIRECTORY = '/fileadmin/area_operatori/prezzi_e_tariffe/';

    private ?AreraWorkbook $workbook = null;
    private ?DomainException $failure = null;
    private string $file = '';

    public function __construct(private readonly HttpDownloader $http) {}

    /** @return array{pd:BigDecimal, ppe:BigDecimal} */
    public function forEdition(string $date): array
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        if ($this->workbook === null) {
            try {
                $html = $this->http->request(self::PAGE, 'ARERA', [CURLOPT_TIMEOUT => 30]);
                $this->file = $this->workbookName($html);
                $content = $this->http->request(self::BASE . self::DIRECTORY . $this->file, 'ARERA', [CURLOPT_TIMEOUT => 30]);
                $this->workbook = AreraWorkbook::read($content);
            } catch (DomainException $error) {
                $this->failure = $error;
                throw $error;
            }
        }
        return $this->workbook->pricesFor($date);
    }

    public function fileName(): string
    {
        return $this->file;
    }

    private function workbookName(string $html): string
    {
        $base = preg_quote(self::BASE, '~');
        $directory = preg_quote(self::DIRECTORY, '~');
        preg_match_all(
            '~<a\b[^>]*\shref\s*=\s*["\'](?:' . $base . ')?' . $directory . '(E[0-9]{4}-smt\.xlsx)(?:\?[^"\']*)?["\']~i',
            $html,
            $matches,
        );
        $files = array_unique($matches[1]);
        if (count($files) !== 1) {
            throw new DomainException('Link al foglio della maggior tutela mancante o ambiguo sul sito ARERA.');
        }
        return $files[0];
    }
}
