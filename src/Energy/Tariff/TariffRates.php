<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/** Parametri di una singola edizione, senza ricorrere a trimestri precedenti o successivi. */
final readonly class TariffRates
{
    public const DOMESTIC = [
        'sigma1', 'sigma2', 'sigma3', 'uc3', 'uc6p_d', 'uc6s_d',
        'asos_dr', 'asos_dnr_f', 'asos_dnr_v', 'arim_dr', 'arim_dnr_f', 'arim_dnr_v',
        'acc_c_nr', 'acc_c_r_h', 'acc_c_r_l', 'iva_c',
    ];

    /**
     * @param array<string, BigDecimal> $values
     * @param array<string,string> $supplements Fonte per ogni parametro integrato fuori dal Portale.
     */
    public function __construct(
        public string $editionDate,
        public array $values,
        public array $supplements = [],
        public bool $capacitySeriesChanged = false,
    ) {}

    /** @return list<string> Lo zero pubblicato è un valore valido. */
    public function missingDomestic(): array
    {
        return array_values(array_diff(self::DOMESTIC, array_keys($this->values)));
    }

    public function needsSupplement(string $code): bool
    {
        return !isset($this->values[$code]) || isset($this->supplements[$code]);
    }

    /** @param array{pd:BigDecimal, ppe:BigDecimal} $prices */
    public function withArera(array $prices): self
    {
        $values = $this->values;
        $sources = $this->supplements;
        foreach ($prices as $code => $price) {
            if ($this->needsSupplement($code)) {
                $values[$code] = $price;
                $sources[$code] = TariffEntity::ARERA;
            }
        }
        return new self($this->editionDate, $values, $sources, $this->capacitySeriesChanged);
    }

    public function keepExistingPrices(self $current): self
    {
        if ($this->editionDate !== $current->editionDate) {
            return $this;
        }
        $values = $this->values;
        $sources = $this->supplements;
        foreach (['pd', 'ppe'] as $code) {
            if ($this->needsSupplement($code) && isset($current->values[$code])) {
                $values[$code] = $current->values[$code];
                unset($sources[$code]);
                if (isset($current->supplements[$code])) {
                    $sources[$code] = $current->supplements[$code];
                }
            }
        }
        return new self($this->editionDate, $values, $sources, $this->capacitySeriesChanged);
    }

    /** Portale Offerte §3.5.1. Il fattore si applica al solo PUN di mercato, prima dello spread. */
    public function punWithLosses(BigDecimal|BigRational $pun): BigDecimal|BigRational|null
    {
        $losses = $this->values['lambda'] ?? null;
        return $losses === null ? null : $pun->multipliedBy($losses->plus(1));
    }

    public function capacity(): ?BigRational
    {
        if (!isset($this->values['cpty_mrkt_1'], $this->values['cpty_mrkt_2'], $this->values['cpty_mrkt_3'])) {
            return null;
        }
        return $this->values['cpty_mrkt_1']->plus($this->values['cpty_mrkt_2'])
            ->plus($this->values['cpty_mrkt_3'])->toBigRational()->dividedBy(3);
    }

    public function dispatch(): BigDecimal|BigRational|null
    {
        if (isset($this->values['corrdisp'])) {
            return $this->values['corrdisp'];
        }
        // Regole del Portale §3.1.3.1. CdispD comprende già la media trimestrale della capacità.
        $capacity = $this->capacity();
        if ($capacity === null) {
            return null;
        }
        if ($this->editionDate >= '2027-03-01' && isset($this->values['cdisp'], $this->values['rstg'])) {
            return $this->values['cdisp']->minus($this->values['rstg'])->toBigRational()->minus($capacity);
        }
        if ($this->editionDate >= '2026-04-01' && $this->editionDate < '2027-03-01' && isset($this->values['cdispd'])) {
            return $this->values['cdispd']->toBigRational()->minus($capacity);
        }
        return null;
    }
}
