<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

final readonly class InspectionChange
{
    public function __construct(
        public string $path,
        public ?string $before,
        public ?string $after,
        public array $price = [],
        public bool $ambiguous = false,
    ) {}

    public function category(): string
    {
        if (in_array($this->path, ['ValiditaOfferta/DATA_INIZIO', 'ValiditaOfferta/DATA_FINE'], true)) {
            return 'dates';
        }
        if ($this->price !== [] && $this->before !== null && $this->after !== null
            && self::parts($this->before) === self::parts($this->after)) {
            return 'format';
        }

        $block = explode('/', $this->path, 2)[0];

        return match ($block) {
            'ComponenteImpresa', 'Sconto', 'TipoPrezzo', 'Dispacciamento',
            'ComponentiRegolate', 'RiferimentiPrezzoEnergia' => 'price',
            default => 'commercial',
        };
    }

    // DECIMAL(24,12) non entra in un solo intero. Separiamo le due parti senza usare float.
    public function priceDifference(): ?string
    {
        if ($this->price === [] || $this->before === null || $this->after === null) {
            return null;
        }

        [$oldInteger, $oldFraction] = self::parts($this->before);
        [$newInteger, $newFraction] = self::parts($this->after);
        $integer = $newInteger - $oldInteger;
        $fraction = $newFraction - $oldFraction;
        $scale = 1_000_000_000_000;
        $integer += intdiv($fraction, $scale);
        $fraction %= $scale;
        if ($integer > 0 && $fraction < 0) {
            $integer--;
            $fraction += $scale;
        } elseif ($integer < 0 && $fraction > 0) {
            $integer++;
            $fraction -= $scale;
        }

        $sign = $integer < 0 || $fraction < 0 ? '-' : '+';
        return sprintf('%s%d.%012d', $sign, abs($integer), abs($fraction));
    }

    /** @return array{int, int} */
    private static function parts(string $amount): array
    {
        $parts = explode('.', $amount, 2);
        $fraction = (int) str_pad($parts[1] ?? '', 12, '0');

        return [(int) $parts[0], str_starts_with($amount, '-') ? -$fraction : $fraction];
    }
}
