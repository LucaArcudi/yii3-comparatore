<?php

declare(strict_types=1);

namespace App\Energy\Catalog;

use DateTimeImmutable;
use DomainException;

final readonly class CatalogHistory
{
    public const FIRST_XML = '2022-01-01';

    public function __construct(private CatalogRepository $catalogs, private OfferPortal $portal) {}

    /** @return array{oldest: string, pending: list<CatalogInput>, missing: list<string>} */
    public function plan(string $from): array
    {
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from);
        if (!$start || $start->format('Y-m-d') !== $from || $from < self::FIRST_XML) {
            throw new DomainException('Indicare una data AAAA-MM-GG dal 2022-01-01 in poi.');
        }
        $oldest = $this->catalogs->oldestDate();
        if ($oldest === null) {
            throw new DomainException('Importare prima il catalogo attuale con energy:import.');
        }
        $pending = $missing = [];
        if ($from < $oldest) {
            $archive = $this->portal->archive($from, $oldest);
            $day = new DateTimeImmutable($oldest);
            do {
                $day = $day->modify('-1 day');
                $date = $day->format('Y-m-d');
                if (isset($archive[$date])) {
                    $pending[] = $archive[$date];
                } else {
                    $missing[] = $date;
                }
            } while ($date > $from);
        }

        return ['oldest' => $oldest, 'pending' => $pending, 'missing' => $missing];
    }
}
