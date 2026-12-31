<?php

declare(strict_types=1);

namespace App\Energy\Offer;

/** Voci da verificare su una singola edizione, prima di confrontare i totali. */
final readonly class PriceReview
{
    private FixedFees $fixed;
    /** @var array<string,OfferComponent> */
    public array $charges;
    /** @var array<string,OfferDiscount> */
    public array $discounts;

    /**
     * @param array<OfferComponent> $components
     * @param array<OfferDiscount> $discounts
     */
    public function __construct(array $components, array $discounts)
    {
        $this->fixed = FixedFees::fromComponents($components);
        $charges = $this->fixed->options;
        foreach ($components as $component) {
            if ($component->option !== null && $component->option !== 'green'
                && ($component->isEnergy() || isset($component->rates[OfferComponent::POWER]))) {
                $charges[$component->option] = $component;
            }
        }
        $this->charges = $charges;

        $groups = $checks = [];
        foreach ($discounts as $discount) {
            if ($discount->rate->isZero()) {
                continue;
            }
            if (str_starts_with($discount->band, 'F')) {
                // Il prezzo unitario potrebbe già comprendere la riduzione.
                $checks[$discount->decisionKey()] = $discount;
            } else {
                $groups[$discount->priceKey()][$discount->decisionKey()] = $discount;
            }
        }
        foreach ($groups as $group) {
            if (count($group) > 1) {
                $checks += $group;
            }
        }
        $this->discounts = $checks;
    }

    /** Una verifica richiesta in un'edizione non modifica lo sconto ordinario dell'altra. */
    public function discountCost(?OfferDiscount $discount, ConsumptionProfile $profile): ?OfferCostLine
    {
        if ($discount === null) {
            return null;
        }
        $key = $discount->decisionKey();
        if (isset($this->discounts[$key]) && $profile->decision($key) === false) {
            return null;
        }
        return $discount->cost($profile);
    }

    /** @return list<string> Solo voci che incidono sul profilo e sui periodi selezionati. */
    public function pending(ConsumptionProfile $profile, bool $recurring = false): array
    {
        $pending = $this->fixed->pending($profile);
        foreach (array_diff_key($this->charges, $this->fixed->options) as $key => $component) {
            if ($profile->decision($key) !== null) {
                continue;
            }
            foreach ($component->rates as $band => $rates) {
                if ($component->isEnergy() && $profile->kwh($band)->isZero()) {
                    continue;
                }
                if (!OfferRate::effective($rates, $profile, $component->isEnergy())->isZero()) {
                    $pending[] = $key;
                    break;
                }
            }
        }
        if ($recurring || $this->discounts === []) {
            return $pending;
        }

        // Due bonus fissi di pari importo non si sovrappongono se i requisiti ne ammettono uno solo.
        $eligible = array_filter($this->discounts, static fn(OfferDiscount $discount): bool => $discount->eligible($profile));
        $counts = array_count_values(array_map(static fn(OfferDiscount $discount): string => $discount->priceKey(), $eligible));
        foreach ($eligible as $key => $discount) {
            if (!str_starts_with($discount->band, 'F') && $counts[$discount->priceKey()] < 2) {
                continue;
            }
            if ($profile->decision($key) === null && $discount->cost($profile)?->amount->isZero() === false) {
                $pending[] = $key;
            }
        }
        return $pending;
    }
}
