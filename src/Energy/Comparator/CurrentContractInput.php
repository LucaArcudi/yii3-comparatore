<?php

declare(strict_types=1);

namespace App\Energy\Comparator;

use App\Energy\Offer\ConsumptionProfile;
use App\Energy\Offer\OfferComponent;
use App\Energy\Offer\PriceAnomaly;
use App\Energy\Offer\SimulationInput;
use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Yiisoft\Validator\Rule\In;
use Yiisoft\Validator\Rule\Regex;
use Yiisoft\Validator\Rule\Required;
use Yiisoft\Validator\RulesProviderInterface;

final class CurrentContractInput implements RulesProviderInterface
{
    public const MANUAL = ['mono', 'dual', 'tri', 'pun'];
    public string $contract = 'none';
    public string $code = '';
    public string $version = '';
    public string $rate = '';
    public string $rate2 = '';
    public string $rate3 = '';
    public string $monthly = '';
    public string $dispatch = '0';
    public string $other = '0';

    public function __construct(private readonly bool $canViewOffers) {}

    public function fill(array $data): void
    {
        foreach (['contract', 'code', 'version', 'rate', 'rate2', 'rate3', 'monthly', 'dispatch', 'other'] as $name) {
            $value = $data[$name] ?? $this->{$name};
            $this->{$name} = is_string($value) ? trim($value) : '';
        }
    }

    /** @return array<string,list<In|Required|Regex>> */
    public function getRules(): array
    {
        $modes = ['none', ...self::MANUAL];
        if ($this->canViewOffers) {
            $modes[] = 'catalog';
        }
        $rules = ['contract' => [new In($modes, strict: true, message: Translate::t('Seleziona un contratto valido.'))]];
        if (in_array($this->contract, self::MANUAL, true)) {
            $prices = match ($this->contract) {
                'tri' => ['rate', 'rate2', 'rate3'],
                'dual' => ['rate', 'rate2'],
                default => ['rate'],
            };
            foreach ([...$prices, 'monthly', 'dispatch', 'other'] as $name) {
                $pattern = match ($name) {
                    'monthly' => '[0-9]{1,9}([.,][0-9]{1,6})?',
                    'dispatch' => SimulationInput::INDEX_PATTERN,
                    'other' => '-?[0-9]{1,9}([.,][0-9]{1,6})?',
                    default => ($this->contract === 'pun' ? '-?' : '') . SimulationInput::INDEX_PATTERN,
                };
                $rules[$name] = [
                    new Required(message: Translate::t('Indica l’importo, anche se è zero.')),
                    new Regex('/^' . $pattern . '$/D', message: Translate::t('Importo non valido.'), skipOnError: true),
                ];
            }
        }

        return $rules;
    }

    public function manualCost(ConsumptionProfile $profile, BigDecimal|BigRational|null $pun): ?BigDecimal
    {
        if (!in_array($this->contract, self::MANUAL, true)) {
            return null;
        }
        $rate = $this->amount($this->rate);
        $energy = match ($this->contract) {
            'mono' => $rate->multipliedBy($profile->kwh()),
            'dual' => $rate->multipliedBy($profile->f1)->plus($this->amount($this->rate2)->multipliedBy($profile->kwh('F23'))),
            'tri' => $rate->multipliedBy($profile->f1)
                ->plus($this->amount($this->rate2)->multipliedBy($profile->f2))
                ->plus($this->amount($this->rate3)->multipliedBy($profile->f3)),
            'pun' => $pun === null ? null : $pun->plus($rate)->multipliedBy($profile->kwh())->toScale(15, RoundingMode::HalfUp),
        };

        return $energy?->plus($this->amount($this->dispatch)->multipliedBy($profile->kwh()))
            ->plus($this->amount($this->monthly)->multipliedBy(12))
            ->plus($this->amount($this->other));
    }

    /** Controlla solo le tariffe della modalità scelta. I campi delle altre modalità restano nel form. */
    public function unusualPrices(BigDecimal|BigRational|null $pun): bool
    {
        $prices = match ($this->contract) {
            'tri' => [$this->rate, $this->rate2, $this->rate3],
            'dual' => [$this->rate, $this->rate2],
            default => [$this->rate],
        };
        foreach ([...$prices, $this->dispatch] as $price) {
            if (PriceAnomaly::unusualRate('F0', $this->amount($price))) {
                return true;
            }
        }
        return ($this->contract === 'pun' && $pun !== null && PriceAnomaly::unusualRate('F0', $pun))
            || PriceAnomaly::unusualRate(OfferComponent::ANNUAL, $this->amount($this->monthly)->multipliedBy(12))
            || PriceAnomaly::unusualRate(OfferComponent::ANNUAL, $this->amount($this->other));
    }

    private function amount(string $value): BigDecimal
    {
        return BigDecimal::of(str_replace(',', '.', $value));
    }
}
