<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use DomainException;
use SimpleXMLElement;

/** Importo riconoscibile nei primi dodici mesi e posizione rispetto all'IVA. */
final readonly class OfferDiscount
{
    /** @param list<string> $conditions */
    private function __construct(
        public string $name,
        public string $band,
        public BigDecimal $rate,
        public array $conditions,
        public ?OfferPeriod $period,
        public string $conditionDescription,
        public bool $afterVat,
        private string $validity,
    ) {}

    public static function fromNode(SimpleXMLElement $node, bool $domestic = false): ?self
    {
        $name = trim((string) $node->NOME);
        $vat = trim((string) $node->IVA_SCONTO);
        if ($name === '' || count($node->NOME ?? []) !== 1 || count($node->PrezziSconto ?? []) !== 1
            || count($node->Condizione ?? []) !== 1 || count($node->VALIDITA ?? []) !== 1
            || count($node->IVA_SCONTO ?? []) !== 1 || !in_array($vat, ['01', '02'], true)
            || !in_array(trim((string) $node->VALIDITA), ['01', '02'], true)) {
            return null;
        }
        $price = $node->PrezziSconto;
        $condition = $node->Condizione;
        if ($price === null || $condition === null) {
            return null;
        }
        $amount = trim((string) $price->PREZZO);
        if (count($price->children() ?? []) !== 3
            || count($price->TIPOLOGIA ?? []) !== 1 || count($price->UNITA_MISURA ?? []) !== 1
            || count($price->PREZZO ?? []) !== 1 || !preg_match('/^[0-9]{1,12}(?:\.[0-9]{1,12})?$/D', $amount)) {
            return null;
        }
        $band = match (trim((string) $price->TIPOLOGIA) . '/' . trim((string) $price->UNITA_MISURA)) {
            '01/01' => OfferComponent::ANNUAL,
            '01/05' => OfferComponent::ONCE,
            '03/03' => match (trim((string) $node->CODICE_COMPONENTE_FASCIA)) {
                '' => 'F0',
                '11' => 'F1',
                '12' => 'F2',
                '13' => 'F3',
                default => null,
            },
            default => null,
        };
        $description = trim((string) $condition->DESCRIZIONE_CONDIZIONE);
        $conditions = self::conditions($condition, $name, $description);
        if ($band === null || $conditions === null
            || ($vat === '02' && (!$domestic || !in_array($band, [OfferComponent::ONCE, OfferComponent::ANNUAL], true)))
            || count($node->CODICE_COMPONENTE_FASCIA ?? []) > 1
            || (isset($node->CODICE_COMPONENTE_FASCIA) && !str_starts_with($band, 'F'))) {
            return null;
        }
        try {
            $period = OfferPeriod::fromNode($node);
        } catch (DomainException) {
            return null;
        }
        if ($period !== null && $band === OfferComponent::ONCE) {
            return null;
        }
        return new self($name, $band, BigDecimal::of($amount), $conditions, $period, $description, $vat === '02', trim((string) $node->VALIDITA));
    }

    /** @return list<string>|null */
    private static function conditions(SimpleXMLElement $condition, string $name, string $description): ?array
    {
        if (count($condition->CONDIZIONE_APPLICAZIONE ?? []) !== 1 || count($condition->DESCRIZIONE_CONDIZIONE ?? []) > 1) {
            return null;
        }
        // SII §7.1, p. 61. Per 99 la conferma riguarda solo lo sconto e il requisito mostrati.
        return match (trim((string) $condition->CONDIZIONE_APPLICAZIONE)) {
            '00' => [],
            '01' => ['email'],
            '02' => ['online'],
            '03' => ['email', 'debit'],
            '99' => $description === '' ? null : ['discount-' . hash('sha256', serialize([$name, $description]))],
            default => null,
        };
    }

    /** La conferma di cumulabilità è distinta dal possesso dei requisiti. */
    public function decisionKey(): string
    {
        return 'credit-' . hash('sha256', serialize([
            $this->name, $this->conditions, $this->validity, $this->priceKey(),
        ]));
    }

    /** Le stesse condizioni economiche possono essere pubblicate con nomi diversi. */
    public function priceKey(): string
    {
        return serialize([$this->band, (string) $this->rate->strippedOfTrailingZeros(), $this->period?->identity(), $this->afterVat]);
    }

    public function eligible(ConsumptionProfile $profile): bool
    {
        return array_diff($this->conditions, $profile->conditions) === [];
    }

    public function cost(ConsumptionProfile $profile): ?OfferCostLine
    {
        if (!$this->eligible($profile)) {
            return null;
        }
        $rate = $this->rate->negated();
        if ($this->period !== null) {
            $rate = $rate->toBigRational()->multipliedBy($this->period->months($profile->startMonth))->dividedBy(12);
        }
        return new OfferCostLine(
            $this->name,
            $this->band,
            $rate,
            $profile,
            discount: true,
            weighted: $this->period !== null,
            declaredRates: [$this->rate],
        );
    }
}
