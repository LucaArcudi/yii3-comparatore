<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use App\Energy\Tariff\TariffRates;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use SimpleXMLElement;

/** Regola di indicizzazione dichiarata dal venditore, senza quotazioni di mercato. */
final readonly class OfferIndex
{
    private function __construct(
        public string $code,
        private string $other,
        private ?string $coefficient,
        private ?string $priceRulesHash,
    ) {}

    public static function fromOffer(SimpleXMLElement $offer): ?self
    {
        $references = $offer->RiferimentiPrezzoEnergia;
        $reference = $references[0] ?? null;
        if ($reference === null || count($references ?? []) !== 1) {
            return null;
        }
        if (count($reference->IDX_PREZZO_ENERGIA ?? []) !== 1
            || count($reference->ALTRO ?? []) > 1 || count($reference->COEFFICIENTE ?? []) > 1) {
            return null;
        }
        /** @var SimpleXMLElement $field */
        foreach ($reference as $field) {
            if (!in_array($field->getName(), ['IDX_PREZZO_ENERGIA', 'ALTRO', 'COEFFICIENTE'], true)) {
                return null;
            }
        }

        $code = trim((string) $reference->IDX_PREZZO_ENERGIA);
        $other = trim((string) $reference->ALTRO);
        if (!in_array($code, ['01', '05', '08', '12', '99'], true) || ($code === '99' && $other === '')) {
            return null;
        }
        $coefficient = null;
        if (isset($reference->COEFFICIENTE)) {
            $value = trim((string) $reference->COEFFICIENTE);
            if (!preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,12})?$/D', $value)) {
                return null;
            }
            $number = BigDecimal::of($value);
            if (!$number->isPositive()) {
                return null;
            }
            $coefficient = (string) $number->strippedOfTrailingZeros();
        }

        $rules = $offer->TipoPrezzo[0] ?? null;
        $rulesHash = $rules !== null && count($offer->TipoPrezzo ?? []) === 1
            ? OfferInput::fingerprint($rules)
            : null;

        return new self($code, $other, $coefficient, $rulesHash);
    }

    public function allowsManualPrice(): bool
    {
        return $this->coefficient === null || $this->coefficient === '1';
    }

    public function allowsPunHistory(): bool
    {
        // SII §7.1, pp. 53–54. La periodicità di fatturazione non cambia l'indice.
        return $this->allowsManualPrice() && in_array($this->code, ['01', '08', '12'], true);
    }

    /** In assenza di lambda resta visibile la sola stima parziale, con l'esclusione segnalata. */
    public function appliedPrice(BigDecimal|BigRational|null $price, ?TariffRates $rates): BigDecimal|BigRational|null
    {
        if ($price === null || !$this->allowsPunHistory()) {
            return $price;
        }
        return $rates?->punWithLosses($price) ?? $price;
    }

    public function incompatibility(self $next): ?string
    {
        return match (true) {
            $this->code !== $next->code || ($this->code === '99' && $this->other !== $next->other) => 'index_changed',
            $this->coefficient !== $next->coefficient => 'coefficient',
            $this->priceRulesHash === null || $this->priceRulesHash !== $next->priceRulesHash => 'index_bands',
            default => null,
        };
    }
}
