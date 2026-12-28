<?php

declare(strict_types=1);

namespace App\Energy\MarketPrice;

use App\Shared\Helpers\Translate;
use Brick\Math\BigDecimal;

final class MarketPricePresenter
{
    public static function month(string $month): string
    {
        return substr($month, 5, 2) . '/' . substr($month, 0, 4);
    }

    public static function period(string $from, string $to): string
    {
        return $from === $to ? self::month($to) : self::month($from) . ' – ' . self::month($to);
    }

    /**
     * @param list<string> $months
     * @return array<string, string>
     */
    public static function options(array $months): array
    {
        $options = [];
        foreach ($months as $month) {
            $options[$month] = self::month($month);
        }

        return $options;
    }

    public static function price(string $value): string
    {
        $decimal = (string) BigDecimal::of($value)->strippedOfTrailingZeros();

        return Translate::locale() === 'it' ? str_replace('.', ',', $decimal) : $decimal;
    }
}
