<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\Tariff\TariffRates;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use InvalidArgumentException;
use SimpleXMLElement;

/** D identifica Dispacciamento, R identifica ComponentiRegolate. I codici delle due sezioni si sovrappongono. */
final readonly class OfferCharges
{
    // SII v5.1 §6 punto 10 e §7.1. I codici storici 03–08 sono nella v4.5.
    private const PARAMETERS = [
        'D02' => 'pd', 'D03' => 'msd', 'D04' => 'modeol', 'D05' => 'uniess',
        'D06' => 'terna', 'D07' => 'capprod', 'D08' => 'interr', 'D10' => 'cpty_mrkt_mt',
        'D11' => 'rst', 'D12' => 'rstg', 'D14' => 'cdispd', 'D15' => 'cdisp', 'R02' => 'ppe',
    ];

    /**
     * @param array<string, BigDecimal|BigRational> $rates
     * @param array<string, array{string,string}> $exclusions
     * @param array<string, list<string>> $choices
     * @param list<string> $supplements
     */
    public function __construct(
        public array $rates = [],
        public array $exclusions = [],
        public array $choices = [],
        public ?string $date = null,
        public array $supplements = [],
        private string $customName = '',
        private ?BigDecimal $reintegration = null,
    ) {}

    public static function fromOffer(SimpleXMLElement $offer, ?TariffRates $tariffs): self
    {
        $customer = trim((string) $offer->DettaglioOfferta?->TIPO_CLIENTE);
        [$codes, $errors, $name, $custom] = self::readCodes($offer);
        $rates = $supplements = [];
        $date = $tariffs?->editionDate;
        foreach ($codes as $code => $_) {
            if (isset($errors[$code])) {
                continue;
            }
            if ($code === 'D99' && $custom !== null) {
                $rates[$code] = $custom;
                continue;
            }
            if (($code === 'D14' && $date !== null && ($date < '2026-04-01' || $date >= '2027-03-01'))
                || ($code === 'D15' && $date !== null && $date < '2027-03-01')) {
                $errors[$code] = ['tariff_date', $code];
                continue;
            }
            $parameter = match ($code) {
                'D01' => 'corrdisp',
                'D09' => 'capacity',
                'D13' => match ($customer) {
                    '01' => 'dispbt_d',
                    '02' => 'dispbt_nd',
                    default => null,
                },
                'R01' => match ($customer) {
                    '01' => 'pcv_c',
                    '02' => 'pcv_a',
                    default => null,
                },
                default => self::PARAMETERS[$code] ?? null,
            };
            if ($parameter === null) {
                $errors[$code] = ['tariff_invalid', $code];
                continue;
            }
            $rate = match ($code) {
                'D01' => $tariffs?->dispatch(),
                'D09' => $tariffs?->capacity(),
                default => $tariffs->values[$parameter] ?? null,
            };
            if ($rate === null || ($code === 'D15' && !isset($tariffs->values['rstg']))) {
                $errors[$code] = ['regulated', $code];
                continue;
            }
            if (isset($tariffs->supplements[$parameter])) {
                if ($tariffs->capacitySeriesChanged) {
                    $errors[$code] = ['tariff_quarter', $code];
                    continue;
                }
                $supplements[] = strtoupper($parameter . ' (' . $tariffs->supplements[$parameter] . ')');
            }
            $rates[$code] = $rate;
        }
        return new self(
            $rates,
            $errors,
            self::choices($codes, $rates, $customer),
            $date,
            $supplements,
            $name,
            $tariffs->values['rstg'] ?? null,
        );
    }

    /** @return array{array<string,true>, array<string,array{string,string}>, string, ?BigDecimal} */
    private static function readCodes(SimpleXMLElement $offer): array
    {
        $codes = $errors = [];
        $name = '';
        $custom = null;
        /** @var SimpleXMLElement $node */
        foreach ($offer->Dispacciamento ?? [] as $node) {
            $code = 'D' . trim((string) $node->TIPO_DISPACCIAMENTO);
            if (isset($codes[$code]) || count($node->TIPO_DISPACCIAMENTO ?? []) !== 1 || count($node->VALORE_DISP ?? []) > 1) {
                $errors[$code] = ['tariff_invalid', $code];
            }
            $codes[$code] = true;
            if ($code === 'D99') {
                $value = trim((string) $node->VALORE_DISP);
                $name = trim((string) $node->NOME);
                if (preg_match('/^\d(?:\.\d{1,6})?$/D', $value)) {
                    $custom = BigDecimal::of($value);
                } else {
                    $errors[$code] = ['tariff_invalid', $code];
                }
            }
        }
        /** @var SimpleXMLElement $group */
        foreach ($offer->ComponentiRegolate ?? [] as $group) {
            foreach ($group->CODICE ?? [] as $item) {
                $code = 'R' . trim((string) $item);
                if (isset($codes[$code])) {
                    $errors[$code] = ['tariff_invalid', $code];
                }
                $codes[$code] = true;
            }
        }

        self::removeOverlaps($codes, $errors);
        return [$codes, $errors, $name, $custom];
    }

    /**
     * @param array<string,true> $codes
     * @param array<string,array{string,string}> $errors
     */
    private static function removeOverlaps(array &$codes, array &$errors): void
    {
        // Il PD include già il mercato della capacità MT. CdispD e Cdisp includono TIDE e capacità.
        if (isset($codes['D02'])) {
            if (isset($codes['D09'])) {
                $errors['D09'] = ['tariff_conflict', 'D09'];
            }
            unset($codes['D10']);
        }
        if (isset($codes['D14']) || isset($codes['D15'])) {
            if (isset($codes['D10'])) {
                $errors['D10'] = ['tariff_conflict', 'D10'];
            }
            unset($codes['D01'], $codes['D09']);
        }
        if (isset($codes['D15'])) {
            unset($codes['D12']);
        }
        $bases = array_intersect_key($codes, array_flip(['D01', 'D02', 'D14', 'D15']));
        $parts = array_intersect_key($codes, array_flip(['D03', 'D04', 'D05', 'D06', 'D07', 'D08']));
        if (count($bases) > 1 || ($parts !== [] && $bases !== [])) {
            foreach ($bases + $parts as $key => $_) {
                $errors[$key] = ['tariff_conflict', $key];
            }
        }
    }

    /**
     * @param array<string,true> $codes
     * @param array<string, BigDecimal|BigRational> $rates
     * @return array<string, list<string>>
     */
    private static function choices(array $codes, array $rates, string $customer): array
    {
        $choices = [];
        if (isset($rates['D99']) && array_diff_key($codes, array_flip(['D99', 'D13', 'R01', 'R02'])) !== []) {
            $choices['custom'] = ['extra', 'total'];
        }
        if (isset($rates['D09'], $rates['D10'])) {
            $choices['capacity'] = ['D09', 'D10'];
        }
        if (isset($rates['D11'], $rates['D12'])) {
            $choices['reintegration'] = ['D11', 'D12'];
        }
        if (isset($rates['D15']) && $customer === '01') {
            $choices['customer'] = ['ordinary', 'vulnerable'];
        }

        return $choices;
    }

    public function canTreatAsAbsent(string $code): bool
    {
        if (isset($this->exclusions[$code])) {
            return false;
        }
        // Un cambio fra due codici di dispacciamento a consumo richiede entrambi i prezzi.
        if ($code !== 'D13' && str_starts_with($code, 'D')) {
            foreach ($this->exclusions as $excluded => $_) {
                if ($excluded !== 'D13' && str_starts_with($excluded, 'D')) {
                    return false;
                }
            }
        }
        return true;
    }

    /** @return array<string, OfferCostLine> */
    public function costs(ConsumptionProfile $profile): array
    {
        $omit = [];
        foreach ($this->choices as $field => $allowed) {
            $selected = $profile->tariffChoices[$field] ?? ($field === 'custom' ? 'extra' : '');
            if (!in_array($selected, $allowed, true)) {
                throw new InvalidArgumentException('Seleziona il corrispettivo applicabile al tuo profilo.');
            }
            if ($field === 'custom' && $selected === 'total') {
                // Il 99 sostituisce le voci variabili di dispacciamento. Restano DispBT, PCV e PPE.
                $omit = array_diff(array_keys($this->rates), ['D99', 'D13', 'R01', 'R02']);
                break;
            }
            if ($field === 'capacity' || $field === 'reintegration') {
                array_push($omit, ...array_diff($allowed, [$selected]));
            }
        }
        $lines = [];
        foreach ($this->rates as $code => $rate) {
            if (in_array($code, $omit, true)) {
                continue;
            }
            if ($code === 'D15' && isset($this->choices['customer']) && ($profile->tariffChoices['customer'] ?? '') === 'vulnerable' && $this->reintegration !== null) {
                $rate = $rate->minus($this->reintegration);
            }
            $band = $code === 'D13' || $code === 'R01' ? OfferComponent::ANNUAL : 'F0';
            $name = $code === 'D99' ? $this->customName : '';
            $lines[$code] = new OfferCostLine($name, $band, $rate, $profile, tariff: $code);
        }
        return $lines;
    }
}
