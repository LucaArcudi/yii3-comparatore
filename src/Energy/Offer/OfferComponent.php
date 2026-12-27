<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use DomainException;
use SimpleXMLElement;

/** Una sola ComponenteImpresa, con tutte le sue fasce o un unico canone annuale. */
final readonly class OfferComponent
{
    public const IDENTITY = ['NOME', 'TIPOLOGIA', 'MACROAREA'];
    public const ANNUAL = 'annual';

    private const BANDS = [
        '01' => ['01' => 'F0'],
        '91' => ['01' => 'F1', '91' => 'F23'],
        '03' => ['01' => 'F1', '02' => 'F2', '03' => 'F3'],
    ];

    /** @param array<string, BigDecimal> $rates */
    private function __construct(
        public string $name,
        public array $rates,
        public ?string $exclusion = null,
    ) {}

    /** @return array<string, self> */
    public static function fromOffer(SimpleXMLElement $offer): array
    {
        $type = $offer->TipoPrezzo;
        $bands = count($type ?? []) === 1 && count($type->TIPOLOGIA_FASCE ?? []) === 1
            ? trim((string) $type->TIPOLOGIA_FASCE)
            : '';
        $components = [];
        /** @var SimpleXMLElement $node */
        foreach ($offer->ComponenteImpresa ?? [] as $node) {
            $identity = [];
            foreach (self::IDENTITY as $field) {
                $identity[] = trim((string) $node->{$field});
            }
            $key = serialize($identity);
            $components[$key] = isset($components[$key])
                ? new self($identity[0], [], 'duplicate')
                : self::fromComponent($node, $identity[0], $bands);
        }

        return $components;
    }

    /** @return array<string, BigDecimal> Importi annui per fascia, senza arrotondamenti. */
    public function annualCosts(ConsumptionProfile $profile): array
    {
        $costs = [];
        foreach ($this->rates as $band => $rate) {
            $costs[$band] = $band === self::ANNUAL ? $rate : $rate->multipliedBy($profile->kwh($band));
        }

        return $costs;
    }

    private static function fromComponent(SimpleXMLElement $node, string $name, string $bands): self
    {
        // Un intervallo senza limiti può essere il prezzo di riserva. Non sommarlo agli altri.
        foreach ($node->IntervalloPrezzi ?? [] as $interval) {
            if (isset($interval->PeriodoValidita)) {
                return new self($name, [], 'period');
            }
            if (isset($interval->CONSUMO_DA) || isset($interval->CONSUMO_A)) {
                return new self($name, [], 'tier');
            }
            if (count($interval->FASCIA_COMPONENTE ?? []) > 1 || count($interval->TIPO_PREZZO ?? []) > 1) {
                return new self($name, [], 'duplicate');
            }
        }

        try {
            $prices = OfferInput::componentPrices($node);
        } catch (DomainException) {
            return new self($name, [], 'invalid');
        }
        $rates = [];
        foreach ($prices as $price) {
            if ($price->priceType !== null && $price->priceType !== '01') {
                return new self($name, [], 'variable');
            }
            if ($price->unit === '01' && $price->band === null && count($prices) === 1) {
                return new self($name, [self::ANNUAL => BigDecimal::of($price->amount)]);
            }
            if ($price->unit !== '03') {
                return new self($name, [], 'unit');
            }
            if (!isset(self::BANDS[$bands])) {
                return new self($name, [], 'unsupported_bands');
            }
            $band = self::BANDS[$bands][$price->band ?? ''] ?? null;
            if ($band === null || isset($rates[$band])) {
                return new self($name, [], 'bands');
            }
            $rates[$band] = BigDecimal::of($price->amount);
        }
        if (count($rates) !== count(self::BANDS[$bands])) {
            return new self($name, [], 'bands');
        }

        ksort($rates);
        return new self($name, $rates);
    }
}
