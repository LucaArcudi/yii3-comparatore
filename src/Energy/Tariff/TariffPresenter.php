<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use App\Shared\Helpers\Translate;

final class TariffPresenter
{
    /** @return array<string,string> */
    public static function sources(): array
    {
        return [
            TariffEntity::PORTAL => Translate::t('Portale Offerte'),
            TariffEntity::ARERA => 'ARERA',
            TariffEntity::SEN => 'SEN',
            TariffEntity::CSV => Translate::t('CSV locale'),
        ];
    }

    public static function source(string $value): string
    {
        return self::sources()[$value] ?? $value;
    }

    public static function unit(string $code): string
    {
        return match ($code) {
            'pcv_c', 'pcv_a', 'dispbt_d', 'dispbt_nd', 'sigma1', 'asos_dnr_f', 'arim_dnr_f' => Translate::t('€/anno'),
            'sigma2', 'uc6s_d' => Translate::t('€/kW/anno'),
            'lambda', 'iva_c' => Translate::t('Coefficiente'),
            default => '€/kWh',
        };
    }
}
