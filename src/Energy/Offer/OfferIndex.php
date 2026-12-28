<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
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
        if (!preg_match('/^[0-9]{2}$/D', $code)) {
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

        return new self($code, trim((string) $reference->ALTRO), $coefficient, $rulesHash);
    }

    public function allowsManualPrice(): bool
    {
        return $this->coefficient === null || $this->coefficient === '1';
    }

    public function allowsPunHistory(): bool
    {
        // Il PUN mensile è uno scenario comune alle fasce. Non dedurre l'indice dal nome dell'offerta.
        return $this->allowsManualPrice()
            && in_array($this->code, ['01', '12'], true)
            && in_array(strtoupper($this->other), ['', 'PUN', 'PUN INDEX GME'], true);
    }

    public function incompatibility(self $next): ?string
    {
        return match (true) {
            $this->code !== $next->code || $this->other !== $next->other => 'index_changed',
            $this->coefficient !== $next->coefficient => 'coefficient',
            $this->priceRulesHash === null || $this->priceRulesHash !== $next->priceRulesHash => 'index_bands',
            default => null,
        };
    }
}
