<?php

declare(strict_types=1);

namespace App\Energy\Municipality;

use App\Shared\Helpers\Translate;

final class MunicipalityPresenter
{
    /** @return array<int,string> */
    public static function statuses(): array
    {
        return [1 => Translate::t('Attivo'), 0 => Translate::t('Cessato')];
    }

    public static function location(array $row, bool $previous = false): string
    {
        $prefix = $previous ? 'previous_' : '';
        if ($row[$prefix . 'name'] === null) {
            return '–';
        }

        return sprintf(
            '%s · %s (%s, %s) · %s (%s)',
            (string) $row[$prefix . 'name'],
            (string) $row[$prefix . 'province_name'],
            (string) $row[$prefix . 'province_abbr'],
            (string) $row[$prefix . 'province_code'],
            (string) $row[$prefix . 'region_name'],
            (string) $row[$prefix . 'region_code'],
        );
    }
}
