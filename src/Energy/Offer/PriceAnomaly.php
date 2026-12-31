<?php

declare(strict_types=1);

namespace App\Energy\Offer;

use Brick\Math\BigDecimal;
use Brick\Math\BigRational;

/** Soglie prudenziali dell'applicazione. Non sostituiscono i prezzi pubblicati. */
final readonly class PriceAnomaly
{
    private const PER_KWH = 1;
    private const PER_KW = 200;
    private const FIXED = 1000;

    private function __construct(
        public string $reason,
        public ?OfferCostLine $line = null,
        public ?string $other = null,
        public BigDecimal|BigRational|null $price = null,
    ) {}

    public static function unusualRate(string $band, BigDecimal|BigRational $rate): bool
    {
        $value = $rate->abs();
        return match ($band) {
            OfferComponent::POWER => $value->isGreaterThanOrEqualTo(self::PER_KW)
                || (!$value->isZero() && $value->isLessThan('0.10')),
            OfferComponent::ANNUAL, OfferComponent::ONCE => $value->isGreaterThanOrEqualTo(self::FIXED),
            default => $value->isGreaterThanOrEqualTo(self::PER_KWH),
        };
    }

    public static function annual(ConsumptionProfile $profile, BigDecimal $sales, ?DomesticBill $bill): ?self
    {
        if (($bill?->total ?? $sales)->isNegative()) {
            return new self('negative');
        }
        $limit = $profile->kwh()->multipliedBy(self::PER_KWH)
            ->plus($profile->power?->multipliedBy(self::PER_KW) ?? 0)->plus(self::FIXED);
        return $sales->isGreaterThanOrEqualTo($limit) ? new self('annual') : null;
    }

    /**
     * @param list<OfferCostLine> $lines
     * @return list<self>
     */
    public static function detect(
        array $lines,
        ConsumptionProfile $profile,
        ?DomesticBill $bill,
        bool $differenceOnly = false,
    ): array {
        $issues = $seen = [];
        $sales = BigDecimal::zero();
        foreach ($lines as $line) {
            $sales = $sales->plus($line->amount);
            if ($line->amount->isZero()) {
                continue;
            }
            foreach ($line->declaredRates ?: [$line->rate] as $rate) {
                if (self::unusualRate($line->band, $rate)) {
                    $issues[] = new self('rate', $line, price: $rate);
                    break;
                }
            }
            if ($line->area === '05' && $line->band !== OfferComponent::ONCE) {
                $issues[] = new self('unit', $line);
            }
            // Confronta solo voci impresa applicate nella stessa macroarea, fascia e unità.
            if ($line->area !== null && $line->component !== null) {
                $key = serialize([$line->area, $line->band, (string) $line->rate->toBigRational()]);
                if (isset($seen[$key])) {
                    $issues[] = new self('overlap', $line, $seen[$key]);
                }
                $seen[$key] = $line->component;
            }
        }

        // Senza una quotazione dell'indice lo spread non è un prezzo completo.
        $annual = $differenceOnly ? null : self::annual($profile, $bill?->sales ?? $sales, $bill);
        if ($annual !== null) {
            $issues[] = $annual;
        }
        return $issues;
    }
}
