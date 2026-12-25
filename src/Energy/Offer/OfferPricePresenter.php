<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Shared\Helpers\Translate;

final readonly class OfferPricePresenter
{
    public function __construct(private array $data) {}

    public function kind(): string
    {
        if ($this->data['kind'] === 'discount') {
            return Translate::t('Sconto');
        }

        return match ($this->data['price_type']) {
            '01' => Translate::t('Componente fissa'),
            '02' => Translate::t('Componente variabile'),
            default => Translate::t('Componente'),
        };
    }

    public function band(bool $singleBand): string
    {
        return match ((string) $this->data['band']) {
            '' => '–',
            '01' => $singleBand ? Translate::t('Monoraria') : 'F1',
            '02', '03', '04', '05', '06' => 'F' . (int) $this->data['band'],
            '07' => 'Peak',
            '08' => 'Off-peak',
            '91' => 'F2 + F3',
            '92' => 'F1 + F3',
            '93' => 'F1 + F2',
            default => (string) $this->data['band'],
        };
    }

    public function amount(): string
    {
        $unit = (string) $this->data['unit'];
        $label = match ($unit) {
            '01' => Translate::t('€/anno'),
            '02' => '€/kW',
            '03' => '€/kWh',
            '05' => '€',
            '06' => '%',
            default => Translate::t('Unità {code}', ['code' => $unit]),
        };

        return self::decimal((string) $this->data['amount'], $unit === '03' ? 6 : 2) . ' ' . $label;
    }

    public function tier(): string
    {
        $from = $this->data['consumption_from'];
        $to = $this->data['consumption_to'];
        if ($from === null && $to === null) {
            return '–';
        }

        return ($from === null ? '0' : self::decimal((string) $from))
            . ' – ' . ($to === null ? '∞' : self::decimal((string) $to)) . ' kWh';
    }

    private static function decimal(string $value, int $minimum = 0): string
    {
        [$integer, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $fraction = str_pad(rtrim($fraction, '0'), $minimum, '0');
        $separator = Translate::locale() === 'it' ? ',' : '.';

        return $integer . ($fraction === '' ? '' : $separator . $fraction);
    }
}
