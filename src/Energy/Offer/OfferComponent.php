<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use DomainException;
use InvalidArgumentException;
use SimpleXMLElement;

/** Una ComponenteImpresa con i prezzi ordinati per fascia o unità di misura. */
final readonly class OfferComponent
{
    public const IDENTITY = ['NOME', 'TIPOLOGIA', 'MACROAREA'];
    public const ANNUAL = 'annual';
    public const POWER = 'power';
    public const ONCE = 'once';

    private const BANDS = [
        '01' => ['01' => 'F0'],
        '91' => ['01' => 'F1', '91' => 'F23'],
        '03' => ['01' => 'F1', '02' => 'F2', '03' => 'F3'],
    ];

    /** @param array<string, non-empty-list<OfferRate>> $rates */
    private function __construct(
        public string $name,
        public string $area,
        public ?string $option,
        public array $rates,
        public ?string $exclusion = null,
    ) {}

    /** @param array<string, non-empty-list<OfferRate>> $rates */
    private static function fromNode(SimpleXMLElement $node, array $rates, ?string $exclusion = null): self
    {
        $name = trim((string) $node->NOME);
        $area = trim((string) $node->MACROAREA);
        $option = match (true) {
            trim((string) $node->TIPOLOGIA) !== '02' => null,
            $area === '06' => 'green',
            default => 'charge-' . hash('sha256', serialize([$area, $name])),
        };
        return new self($name, $area, $option, $rates, $exclusion);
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
                ? self::fromNode($node, [], 'duplicate')
                : self::fromComponent($node, $bands);
        }

        return $components;
    }

    /**
     * @param array<self> $components
     * @return list<OfferCostLine>
     */
    public static function costs(array $components, ConsumptionProfile $profile, BigDecimal|BigRational|null $price, ?int $includedKwh = null): array
    {
        $lines = [];
        $hasEnergy = $applied = false;
        foreach ($components as $component) {
            $hasEnergy = $hasEnergy || $component->canPriceEnergy();
            if ($component->option !== null) {
                $include = $profile->decision($component->option) ?? in_array($component->option, $profile->conditions, true);
                if (!$include) {
                    continue;
                }
            }
            // Tutte le voci a consumo hanno le stesse fasce. L'indice va addebitato una volta sola.
            $first = !$applied && $component->canPriceEnergy();
            array_push($lines, ...$component->annualCosts($profile, $first ? $price : null, $includedKwh));
            $applied = $applied || $first;
        }
        if ($hasEnergy && !$applied) {
            throw new InvalidArgumentException('Seleziona almeno una voce a consumo.');
        }
        return $lines;
    }

    /** @return list<OfferCostLine> */
    private function annualCosts(ConsumptionProfile $profile, BigDecimal|BigRational|null $indexPrice, ?int $includedKwh): array
    {
        $costs = [];
        foreach ($this->rates as $band => $rates) {
            $adjusted = $includedKwh !== null && $band === 'F0' ? $profile->kwh()->minus($includedKwh) : null;
            if ($indexPrice !== null) {
                $costs[] = new OfferCostLine(null, $band, $indexPrice, $profile, adjustedKwh: $adjusted);
            }
            [$rate, $declared] = OfferRate::applied($rates, $profile, $this->isEnergy());
            $costs[] = new OfferCostLine(
                $this->name,
                $band,
                $rate,
                $profile,
                weighted: count($rates) > 1,
                adjustedKwh: $adjusted,
                area: $this->area,
                declaredRates: $declared,
            );
        }

        return $costs;
    }

    public function isEnergy(): bool
    {
        return isset($this->rates['F0']) || isset($this->rates['F1']);
    }

    /** L'opzione verde da sola non fornisce il prezzo dell'energia (SII §6, punto 12). */
    public function canPriceEnergy(): bool
    {
        return $this->isEnergy() && $this->option !== 'green';
    }

    public function comparisonKey(): string
    {
        // Il nome non entra nell'abbinamento delle voci rinominate. Serve comunque una coppia univoca.
        $option = $this->option === null ? 'standard' : 'optional';
        return serialize([$this->area, $option, array_keys($this->rates)]);
    }

    /** Dopo l'abbinamento conserva nome e prezzi della nuova edizione con una sola scelta per la coppia. */
    public function withPreviousOption(self $previous): self
    {
        if ($previous->option === $this->option) {
            return $this;
        }
        return new self($this->name, $this->area, $previous->option, $this->rates, $this->exclusion);
    }

    private static function fromComponent(SimpleXMLElement $node, string $bands): self
    {
        if (count($node->MACROAREA ?? []) > 1 || count($node->TIPOLOGIA ?? []) > 1 || count($node->NOME ?? []) > 1) {
            return self::fromNode($node, [], 'duplicate');
        }
        $area = trim((string) $node->MACROAREA);
        if (!in_array($area, ['01', '02', '04', '05', '06'], true)
            || !in_array(trim((string) $node->TIPOLOGIA), ['01', '02'], true)) {
            return self::fromNode($node, [], 'invalid');
        }
        try {
            $prices = OfferInput::componentPrices($node);
        } catch (DomainException) {
            return self::fromNode($node, [], 'invalid');
        }

        $rates = [];
        $unit = $prices[0]->unit;
        $expected = match ($unit) {
            '01' => ['' => self::ANNUAL],
            '02' => ['' => self::POWER],
            '03' => self::BANDS[$bands] ?? [],
            '05' => ['' => self::ONCE],
            default => null,
        };
        if ($expected === null || ($unit === '05' && count($prices) !== 1)
            || ($area === '02' && $unit !== '03')
            || ($unit === '03' && !in_array($area, ['02', '04', '06'], true))) {
            return self::fromNode($node, [], 'unit');
        }
        try {
            foreach ($prices as $i => $price) {
                $interval = $node->IntervalloPrezzi[$i] ?? null;
                if ($interval === null) {
                    return self::fromNode($node, [], 'invalid');
                }
                foreach (['FASCIA_COMPONENTE', 'TIPO_PREZZO', 'CONSUMO_DA', 'CONSUMO_A'] as $field) {
                    /** @var SimpleXMLElement|null $value */
                    $value = $interval->{$field};
                    if (count($value ?? []) > 1) {
                        return self::fromNode($node, [], 'duplicate');
                    }
                }
                if ($price->priceType !== null && $price->priceType !== '01') {
                    return self::fromNode($node, [], 'price_type');
                }
                if ($price->unit !== $unit || ($unit !== '03' && $price->band !== null)) {
                    return self::fromNode($node, [], 'unit');
                }
                $rate = OfferRate::fromPrice($price, $interval);
                if ($expected === []) {
                    return self::fromNode($node, [], $rate->hasTier() ? 'tier' : 'unsupported_bands');
                }
                $band = $expected[$price->band ?? ''] ?? null;
                if ($band === null) {
                    return self::fromNode($node, [], 'bands');
                }
                $rates[$band][] = $rate;
            }
            foreach ($rates as $band => $intervals) {
                $rates[$band] = OfferRate::ordered($intervals);
            }
            if (count($rates) !== count($expected)) {
                return self::fromNode($node, [], 'bands');
            }
        } catch (DomainException $error) {
            return self::fromNode($node, [], $error->getMessage());
        }

        ksort($rates);
        return self::fromNode($node, $rates);
    }
}
