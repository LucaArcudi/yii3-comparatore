<?php

declare(strict_types=1);

namespace App\Energy\Offer;

/** Quote di commercializzazione annue che possono essere l'unica quota fissa del venditore. */
final readonly class FixedFees
{
    /**
     * @param array<string,OfferComponent> $options
     * @param list<OfferComponent> $standard
     */
    private function __construct(public array $options, private array $standard) {}

    /** @param array<OfferComponent> $components */
    public static function fromComponents(array $components): self
    {
        $options = $standard = [];
        foreach ($components as $component) {
            $rates = $component->rates[OfferComponent::ANNUAL] ?? [];
            if ($component->area !== '01' || $rates === []) {
                continue;
            }
            $positive = array_filter($rates, static fn(OfferRate $rate): bool => $rate->price->isPositive());
            if ($component->option === null) {
                // Una quota standard positiva in tutti i periodi e scaglioni è sempre presente.
                if (count($positive) === count($rates)) {
                    return new self([], []);
                }
                if ($positive !== []) {
                    $standard[] = $component;
                }
            } elseif ($positive !== []) {
                $options[$component->option] = $component;
            }
        }
        return new self($options, $standard);
    }

    /** @return list<string> Solo le quote positive per il profilo simulato richiedono conferma. */
    public function pending(ConsumptionProfile $profile): array
    {
        if ($this->options === []) {
            return [];
        }
        foreach ($this->standard as $fee) {
            if (self::positive($fee, $profile)) {
                return [];
            }
        }
        $pending = [];
        foreach ($this->options as $key => $fee) {
            if ($profile->fixedFeeChoice($key) === null && self::positive($fee, $profile)) {
                $pending[] = $key;
            }
        }
        return $pending;
    }

    private static function positive(OfferComponent $fee, ConsumptionProfile $profile): bool
    {
        return OfferRate::effective($fee->rates[OfferComponent::ANNUAL], $profile, false)->isPositive();
    }
}
