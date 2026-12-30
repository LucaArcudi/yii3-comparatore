<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\Tariff\TariffRates;
use Brick\Math\BigDecimal;

/** Stima annuale domestica a parametri costanti, Portale Offerte v4.4 §§3.1.4–6 e 3.5. */
final readonly class DomesticBill
{
    public BigDecimal $vat;
    public BigDecimal $total;

    private function __construct(
        public BigDecimal $sales,
        public ?BigDecimal $network,
        public ?BigDecimal $system,
        public BigDecimal $excise,
        private BigDecimal $vatRate,
        public ?BigDecimal $afterVat,
    ) {
        $base = $sales->plus($network ?? 0)->plus($system ?? 0)->plus($excise);
        $this->vat = $base->multipliedBy($vatRate);
        $this->total = $base->plus($this->vat)->plus($afterVat ?? 0);
    }

    /** Gli sconti dopo IVA hanno segno negativo e sono separati dalla vendita imponibile. */
    public static function calculate(
        TariffRates $rates,
        ConsumptionProfile $profile,
        BigDecimal $sales,
        ?BigDecimal $afterVat = null,
        bool $inclusive = false,
    ): ?self {
        $power = $profile->power;
        if ($power === null || $profile->resident === null || $rates->missingDomestic() !== []) {
            return null;
        }
        $r = $rates->values;
        $kwh = $profile->kwh();
        $network = $system = null;
        if (!$inclusive) {
            $network = $r['sigma1']
                ->plus($r['sigma2']->plus($r['uc6s_d'])->multipliedBy($power))
                ->plus($r['sigma3']->plus($r['uc3'])->plus($r['uc6p_d'])->multipliedBy($kwh));
            $system = $profile->resident
                ? $r['asos_dr']->plus($r['arim_dr'])->multipliedBy($kwh)
                : $r['asos_dnr_f']->plus($r['arim_dnr_f'])
                    ->plus($r['asos_dnr_v']->plus($r['arim_dnr_v'])->multipliedBy($kwh));
        }
        $excise = match (true) {
            !$profile->resident => $r['acc_c_nr']->multipliedBy($kwh),
            $power->isGreaterThan(3) => $r['acc_c_r_h']->multipliedBy($kwh),
            default => $r['acc_c_r_l']->multipliedBy(self::taxableConsumption($kwh)),
        };

        return new self($sales, $network, $system, $excise, $r['iva_c'], $afterVat);
    }

    /** Residente fino a 3 kW. Oltre 2.640 kWh l'esenzione si riduce di un kWh per ogni kWh in più. */
    private static function taxableConsumption(BigDecimal $kwh): BigDecimal
    {
        if ($kwh->isLessThanOrEqualTo(1800)) {
            return BigDecimal::zero();
        }
        $recovery = BigDecimal::max(0, $kwh->minus(2640));
        $exempt = BigDecimal::max(0, BigDecimal::of(1800)->minus($recovery));
        return $kwh->minus($exempt);
    }

    /** Ricalcola anche l'IVA per il confronto con un contratto già attivo. */
    public function recurring(BigDecimal $sales): self
    {
        return new self($sales, $this->network, $this->system, $this->excise, $this->vatRate, null);
    }
}
