<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Brick\Math\BigDecimal;
use DateTimeImmutable;
use DomainException;

final class TariffCsvReader
{
    /** Parametri elettrici che possono incidere diversamente sulle offerte. */
    private const REQUIRED = [
        'cpty_mrkt_1', 'cpty_mrkt_2', 'cpty_mrkt_3', 'cpty_mrkt_mt',
        'rst', 'rstg', 'dispbt_d', 'dispbt_nd', 'pcv_c', 'pcv_a',
    ];
    private const OTHER = [
        'corrdisp', 'cdispd', 'cdisp', 'pd', 'ppe', 'lambda',
        'msd', 'modeol', 'uniess', 'terna', 'capprod', 'interr',
    ];

    public function fileDate(string $name): string
    {
        if (!preg_match('/^PO_Parametri_Mercato_Libero_E_([1-9]\d{7})\.csv$/D', $name, $matches)) {
            throw new DomainException('Nome file atteso PO_Parametri_Mercato_Libero_E_AAAAMMGG.csv.');
        }
        $date = DateTimeImmutable::createFromFormat('!Ymd', $matches[1]);
        if ($date === false || $date->format('Ymd') !== $matches[1]) {
            throw new DomainException('Data del CSV dei parametri non valida.');
        }

        return $date->format('Y-m-d');
    }

    public function read(string $name, string $content, ?string $supplement = null): TariffRates
    {
        $date = $this->fileDate($name);
        $values = $supplements = [];
        foreach ($this->rows($content, ['nome_parametro', 'valore', 'descrizione']) as $row) {
            $code = strtolower($row['nome_parametro']);
            if (!in_array($code, self::REQUIRED, true) && !in_array($code, self::OTHER, true)
                && !in_array($code, TariffRates::DOMESTIC, true)) {
                continue;
            }
            if (isset($values[$code])) {
                throw new DomainException("Parametro $code ripetuto.");
            }
            $values[$code] = $this->amount($row['valore'], $code);
            if (in_array($code, ['iva_c', 'lambda'], true) && ($values[$code]->isNegative() || $values[$code]->isGreaterThan(1))) {
                throw new DomainException($code === 'lambda'
                    ? 'Fattore di perdita di rete fuori intervallo.'
                    : 'Aliquota IVA domestica fuori intervallo.');
            }
        }
        $required = self::REQUIRED;
        if ($date >= '2026-04-01' && $date < '2027-03-01') {
            $required[] = 'cdispd';
        } elseif ($date >= '2027-03-01') {
            $required[] = 'cdisp';
        }
        $missing = array_diff($required, array_keys($values));
        if ($missing !== []) {
            throw new DomainException('CSV incompleto. Mancano ' . implode(', ', $missing) . '.');
        }

        $source = $supplement === null ? TariffEntity::SEN : TariffEntity::CSV;
        $supplement ??= file_get_contents(__DIR__ . '/resources/tutela.csv') ?: '';
        $matched = false;
        foreach ($this->rows($supplement, ['dal', 'al', 'pd', 'ppe']) as $row) {
            $from = $row['dal'];
            $to = $row['al'];
            foreach ([$from, $to] as $day) {
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
                if ($parsed === false || $parsed->format('Y-m-d') !== $day || $from > $to) {
                    throw new DomainException('Periodo non valido nella tabella della maggior tutela.');
                }
            }
            if ($date < $from || $date > $to) {
                continue;
            }
            if ($matched) {
                throw new DomainException('Periodi sovrapposti nella tabella della maggior tutela.');
            }
            $matched = true;
            foreach (['pd', 'ppe'] as $code) {
                if (!isset($values[$code])) {
                    $values[$code] = $this->amount($row[$code], $code);
                    $supplements[$code] = $source;
                }
            }
        }
        return new TariffRates($date, $values, $supplements);
    }

    private function amount(string $price, string $code): BigDecimal
    {
        if (!preg_match('/^-?[0-9]{1,12}(?:\.[0-9]{1,12})?$/D', $price)) {
            throw new DomainException("Valore non valido per $code.");
        }
        return BigDecimal::of($price);
    }

    /**
     * @param list<string> $header
     * @return iterable<array<string,string>>
     */
    private function rows(string $content, array $header): iterable
    {
        $lines = explode("\n", trim(str_replace(["\r\n", "\r", "\xEF\xBB\xBF"], ["\n", "\n", ''], $content)));
        foreach ($lines as $i => $line) {
            $row = array_map(static fn(?string $v): string => trim((string) $v), str_getcsv($line, ',', '"', ''));
            if ($i === 0) {
                if ($row !== $header) {
                    throw new DomainException('Intestazione CSV dei parametri non riconosciuta.');
                }
            } elseif (count($row) !== count($header)) {
                throw new DomainException('Colonne non valide alla riga ' . ($i + 1) . '.');
            } else {
                yield array_combine($header, $row);
            }
        }
    }
}
