<?php

declare(strict_types=1);

namespace App\Energy\Tariff;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/** Parametri di una singola edizione, senza ricorrere a trimestri precedenti o successivi. */
final readonly class TariffRates
{
    /**
     * @param array<string, BigDecimal> $values
     * @param array<string,string> $supplements Fonte per ogni parametro integrato fuori dal Portale.
     */
    public function __construct(
        public string $editionDate,
        public array $values,
        public array $supplements = [],
    ) {}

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
        return new self($this->editionDate, $values, $sources);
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
        return new self($this->editionDate, $values, $sources);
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
