<?php

declare(strict_types=1);

namespace App\Shared\Helpers;

use DateTimeImmutable;
use DateTimeZone;

final class AppTime
{
    public const DISPLAY_ZONE = 'Europe/Rome';

    // Solo istanti tecnici salvati in UTC. Le date di calendario e i valori XML restano invariati.
    public static function formatLocal(?string $utc, bool $withSeconds = false, string $empty = '-'): string
    {
        if ($utc === null || $utc === '') {
            return $empty;
        }

        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone(self::DISPLAY_ZONE))
            ->format($withSeconds ? 'd/m/Y H:i:s' : 'd/m/Y H:i');
    }

    /** @return array{string, string} Inizio incluso, fine esclusa. */
    public static function utcRangeForDay(string $day): array
    {
        $start = new DateTimeImmutable($day . ' 00:00:00', new DateTimeZone(self::DISPLAY_ZONE));
        // Calcola la seconda mezzanotte in ora locale. Il giorno può durare 23 o 25 ore.
        $end = $start->modify('+1 day');
        $utc = new DateTimeZone('UTC');

        return [
            $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            $end->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }
}
