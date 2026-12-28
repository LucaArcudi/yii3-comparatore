<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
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

    // Varianti esplicite trovate nel catalogo. Non basta che il nome contenga "PUN" o "spread".
    private const SPREAD_NAMES = [
        'SPREAD', 'SPREAD ENERGIA', 'SPREAD SU INDICE', 'SPREAD PUN',
        'SPREAD SU PUN', 'SPREAD SUL PUN', 'PUN_SPREAD', 'DELTA SU PUN',
    ];

    public string $name;
    public bool $isSpread;

    /** @param array<string, BigDecimal> $rates */
    private function __construct(
        SimpleXMLElement $node,
        public array $rates,
        public ?string $exclusion = null,
    ) {
        $this->name = trim((string) $node->NOME);
        $this->isSpread = trim((string) $node->MACROAREA) === '04'
            && in_array(strtoupper($this->name), self::SPREAD_NAMES, true);
    }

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
                ? new self($node, [], 'duplicate')
                : self::fromComponent($node, $bands);
        }

        return $components;
    }

    /** @return list<OfferCostLine> Una riga per fascia, con l'eventuale indice separato dallo spread. */
    public function annualCosts(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice = null): array
    {
        $costs = [];
        foreach ($this->rates as $band => $rate) {
            if ($indexPrice !== null && $this->isSpread) {
                $costs[] = new OfferCostLine(null, $band, $indexPrice, $profile);
            }
            $costs[] = new OfferCostLine($this->name, $band, $rate, $profile);
        }

        return $costs;
    }

    public function isAnnual(): bool
    {
        return isset($this->rates[self::ANNUAL]);
    }

    private static function fromComponent(SimpleXMLElement $node, string $bands): self
    {
        if (count($node->MACROAREA ?? []) > 1) {
            return new self($node, [], 'duplicate');
        }
        // Un intervallo senza limiti può essere il prezzo di riserva. Non sommarlo agli altri.
        foreach ($node->IntervalloPrezzi ?? [] as $interval) {
            if (isset($interval->PeriodoValidita)) {
                return new self($node, [], 'period');
            }
            if (isset($interval->CONSUMO_DA) || isset($interval->CONSUMO_A)) {
                return new self($node, [], 'tier');
            }
            if (count($interval->FASCIA_COMPONENTE ?? []) > 1 || count($interval->TIPO_PREZZO ?? []) > 1) {
                return new self($node, [], 'duplicate');
            }
        }

        try {
            $prices = OfferInput::componentPrices($node);
        } catch (DomainException) {
            return new self($node, [], 'invalid');
        }
        $rates = [];
        foreach ($prices as $price) {
            if ($price->priceType !== null && $price->priceType !== '01') {
                return new self($node, [], 'price_type');
            }
            if ($price->unit === '01' && $price->band === null && count($prices) === 1) {
                return new self($node, [self::ANNUAL => BigDecimal::of($price->amount)]);
            }
            if ($price->unit !== '03') {
                return new self($node, [], 'unit');
            }
            if (!isset(self::BANDS[$bands])) {
                return new self($node, [], 'unsupported_bands');
            }
            $band = self::BANDS[$bands][$price->band ?? ''] ?? null;
            if ($band === null || isset($rates[$band])) {
                return new self($node, [], 'bands');
            }
            $rates[$band] = BigDecimal::of($price->amount);
        }
        if (count($rates) !== count(self::BANDS[$bands])) {
            return new self($node, [], 'bands');
        }

        ksort($rates);
        return new self($node, $rates);
    }
}
