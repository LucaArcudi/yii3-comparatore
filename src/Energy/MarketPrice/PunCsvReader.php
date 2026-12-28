<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use App\Shared\Helpers\AppTime;
use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PunCsvReader
{
    /** @return non-empty-array<string, BigDecimal> Prezzi in €/kWh per mese (AAAA-MM). */
    public function read(string $csv): array
    {
        if (!mb_check_encoding($csv, 'UTF-8')) {
            $csv = mb_convert_encoding($csv, 'UTF-8', 'Windows-1252') ?: '';
        }
        $rows = explode("\n", str_replace(["\r\n", "\r"], "\n", trim($csv)));
        $header = $this->fields(str_replace("\xEF\xBB\xBF", '', array_shift($rows)));
        $monthColumn = $this->column($header, 'AnnoMese');
        $priceColumn = $this->column($header, 'PUN (€/kWh)');
        $currentMonth = (new DateTimeImmutable('now', new DateTimeZone(AppTime::DISPLAY_ZONE)))->format('Y-m');
        $prices = [];
        foreach ($rows as $i => $line) {
            $fields = $this->fields($line);
            $number = $i + 2;
            if (count($fields) !== count($header)) {
                throw new DomainException("Numero di colonne errato alla riga $number.");
            }
            $date = $fields[$monthColumn];
            if (!preg_match('/^[1-9]\d{3}(0[1-9]|1[0-2])$/D', $date)) {
                throw new DomainException("Mese non valido alla riga $number.");
            }
            $month = substr($date, 0, 4) . '-' . substr($date, 4);
            if ($month >= $currentMonth || isset($prices[$month])) {
                throw new DomainException("Mese $month non concluso o ripetuto.");
            }
            $price = $fields[$priceColumn];
            if (!preg_match('/^[0-9](?:[.,][0-9]{1,12})?$/D', $price)) {
                throw new DomainException("PUN non valido per il mese $month.");
            }
            $prices[$month] = BigDecimal::of(str_replace(',', '.', $price));
        }
        if ($prices === []) {
            throw new DomainException('Il CSV non contiene prezzi mensili.');
        }
        ksort($prices);
        $expected = array_key_first($prices);
        foreach (array_keys($prices) as $month) {
            if ($month !== $expected) {
                throw new DomainException("Storico PUN incompleto. Manca il mese $expected.");
            }
            $expected = (new DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m');
        }

        return $prices;
    }

    /** @return list<string> */
    private function fields(string $line): array
    {
        return array_map(static fn(?string $field): string => trim((string) $field), str_getcsv($line, ';', '"', ''));
    }

    /** @param list<string> $header */
    private function column(array $header, string $label): int
    {
        $columns = array_keys($header, $label, true);
        if (count($columns) !== 1) {
            throw new DomainException("Colonna $label mancante o ripetuta nel CSV.");
        }

        return $columns[0];
    }
}
