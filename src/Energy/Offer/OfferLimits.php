<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use SimpleXMLElement;

/** Requisiti di accesso dichiarati dal venditore, distinti dagli scaglioni di prezzo. */
final readonly class OfferLimits
{
    public function __construct(
        public ?BigDecimal $minimumPower = null,
        public ?BigDecimal $maximumPower = null,
        public ?BigDecimal $minimumConsumption = null,
        public ?BigDecimal $maximumConsumption = null,
        private string $residence = '',
    ) {}

    public static function fromOffer(SimpleXMLElement $offer): self
    {
        $terms = $offer->CaratteristicheOfferta;
        return new self(
            self::limit((string) $terms?->POTENZA_MIN),
            self::limit((string) $terms?->POTENZA_MAX),
            self::limit((string) $terms?->CONSUMO_MIN),
            self::limit((string) $terms?->CONSUMO_MAX),
            trim((string) $offer->DettaglioOfferta?->DOMESTICO_RESIDENTE),
        );
    }

    public function allowsResidence(bool $resident): bool
    {
        return in_array($this->residence, ['', '03', $resident ? '01' : '02'], true);
    }

    public function hasPowerLimits(): bool
    {
        return $this->minimumPower !== null || $this->maximumPower !== null;
    }

    /** @return array<string, BigDecimal> Limiti superati dal profilo, con il relativo valore. */
    public function violations(ConsumptionProfile $profile): array
    {
        $violations = [];
        $power = $profile->power;
        $total = $profile->kwh();
        if ($power !== null && $this->minimumPower !== null && $power->isLessThan($this->minimumPower)) {
            $violations['power_min'] = $this->minimumPower;
        }
        if ($power !== null && $this->maximumPower !== null && $power->isGreaterThan($this->maximumPower)) {
            $violations['power_max'] = $this->maximumPower;
        }
        if ($this->minimumConsumption !== null && $total->isLessThan($this->minimumConsumption)) {
            $violations['consumption_min'] = $this->minimumConsumption;
        }
        if ($this->maximumConsumption !== null && $total->isGreaterThan($this->maximumConsumption)) {
            $violations['consumption_max'] = $this->maximumConsumption;
        }
        return $violations;
    }

    private static function limit(string $value): ?BigDecimal
    {
        $value = trim($value);
        if (!preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,12})?$/D', $value)) {
            return null;
        }
        $limit = BigDecimal::of($value);
        return $limit->isPositive() ? $limit : null;
    }
}
