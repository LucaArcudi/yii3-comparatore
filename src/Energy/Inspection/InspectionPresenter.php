<?php

declare(strict_types=1);

namespace App\Energy\Inspection;

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\Offer\OfferPricePresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\Badge;

final class InspectionPresenter
{
    /** @return array<string, string> */
    public static function statuses(): array
    {
        return [
            'review' => Translate::t('Da verificare'),
            'dates' => Translate::t('Solo date'),
            'changed' => Translate::t('Modificate'),
            'new' => Translate::t('Nuove'),
            'returned' => Translate::t('Rientrate'),
            'removed' => Translate::t('Uscite'),
            'unchanged' => Translate::t('Invariate'),
            'all' => Translate::t('Tutti i codici'),
            'price' => Translate::t('Condizioni economiche'),
            'commercial' => Translate::t('Condizioni commerciali'),
            'mixed' => Translate::t('Economiche e commerciali'),
            'format' => Translate::t('Formato importo'),
        ];
    }

    public static function badge(string $status): string
    {
        $variant = match ($status) {
            'price', 'mixed' => 'warning',
            'commercial', 'format' => 'primary',
            'new', 'returned' => 'success',
            'dates' => 'info',
            default => 'secondary',
        };

        return Badge::render(self::statuses()[$status], $variant);
    }

    /** @param list<string> $paths */
    public static function reason(array $paths): string
    {
        $labels = [];
        foreach ($paths as $path) {
            $label = match (true) {
                $path === 'ValiditaOfferta/DATA_INIZIO' => Translate::t('Inizio validità'),
                $path === 'ValiditaOfferta/DATA_FINE' => Translate::t('Fine validità'),
                str_starts_with($path, 'DettaglioOfferta/ModalitaAttivazione/') => Translate::t('Canali di attivazione'),
                str_starts_with($path, 'MetodoPagamento/') => Translate::t('Metodi di pagamento'),
                str_starts_with($path, 'ComponenteImpresa/') => Translate::t('Componente di prezzo'),
                str_starts_with($path, 'Sconto/') => Translate::t('Sconto'),
                default => explode('/', $path, 2)[0],
            };
            $labels[$label] = true;
        }

        return implode(' · ', array_keys($labels));
    }

    public static function field(InspectionChange $change): string
    {
        if ($change->price === []) {
            return self::reason([$change->path]);
        }
        $price = new OfferPricePresenter($change->price);
        $labels = [(string) $change->price['component']];
        if ($change->price['band'] !== '') {
            $side = $change->after === null ? 'before' : 'after';
            $labels[] = $price->band($change->price[$side] === '01');
        }
        if ($price->tier() !== '–') {
            $labels[] = $price->tier();
        }

        return implode(' · ', $labels);
    }

    public static function value(InspectionChange $change, ?string $value): string
    {
        if ($value === null) {
            return '–';
        }
        if ($change->category() === 'dates') {
            return str_replace('_', ' ', $value);
        }
        if ($change->price !== [] && $change->category() !== 'format') {
            return (new OfferPricePresenter($change->price + ['amount' => $value]))->amount();
        }

        return $value === '' ? Translate::t('Campo vuoto') : $value;
    }

    public static function difference(InspectionChange $change): string
    {
        return match (true) {
            $change->ambiguous => Translate::t('Abbinamento ambiguo'),
            $change->before === null => Translate::t('Aggiunto'),
            $change->after === null => Translate::t('Rimosso'),
            $change->category() === 'format' => Translate::t('Stesso importo'),
            $change->price !== [] => self::value($change, $change->priceDifference()),
            default => Translate::t('Modificato'),
        };
    }

    public static function version(array $row, string $side): string
    {
        if ($row[$side . '_id'] === null) {
            return Translate::t('Assente dal catalogo');
        }

        return (string) $row[$side . '_name'] . ' · '
            . CatalogPresenter::date((string) $row[$side . '_start'], true) . ' – '
            . CatalogPresenter::date((string) $row[$side . '_end'], true);
    }
}
