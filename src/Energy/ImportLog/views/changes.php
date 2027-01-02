<?php

declare(strict_types=1);

use App\Energy\Catalog\CatalogPresenter;
use App\Energy\ImportLog\ImportLogEntity;
use App\Energy\MarketPrice\MarketPricePresenter;
use App\Energy\Municipality\MunicipalityPresenter;
use App\Energy\Tariff\TariffPresenter;
use App\Shared\Helpers\Translate;
use App\Shared\Widgets\DataView\Grid;
use App\Shared\Widgets\Filters\FilterModal;
use Yiisoft\Data\Db\QueryDataReader;
use Yiisoft\Html\Html;
use Yiisoft\Yii\DataView\GridView\Column\DataColumn;
use Yiisoft\View\WebView;

/**
 * @var array<string,mixed> $data
 * @var QueryDataReader $changes
 * @var string $importType
 * @var string|null $type
 * @var int $changeCount
 * @var int|null $recoveredCount
 * @var bool $canViewOffer
 * @var string $baseUrl
 * @var string $backUrl
 * @var string $currentUrl
 * @var array<string,string> $operations
 * @var array<string,string> $filters
 * @var array<string,array> $filterRules
 * @var callable $gridUrlCreator
 */

$recovered = $recoveredCount !== null;
if ($recoveredCount !== null) {
    echo Html::div(Translate::t(
        'Questa esecuzione precede lo storico delle variazioni. Il report mostra le righe recuperate ({count} su {total}). I valori precedenti alle rettifiche non sono disponibili.',
        ['count' => $recoveredCount, 'total' => $changeCount],
    ), ['class' => $recoveredCount < $changeCount ? 'alert alert-warning' : 'alert alert-info']);
    if ($recoveredCount === 0) {
        return;
    }
}

$modalId = 'energy-import-changes-filters';
$fields = [];
if (!$recovered) {
    $fields[] = [
        'name' => 'operation',
        'label' => Translate::t('Variazione'),
        'widget' => 'selectFilter',
        'options' => $operations,
        'prompt' => Translate::t('Tutte le variazioni'),
        'validationRules' => $filterRules['operation'],
    ];
}
$fields[] = [
    'name' => 'search',
    'label' => match ($importType) {
        ImportLogEntity::CATALOG => Translate::t('Codice o nome offerta'),
        ImportLogEntity::PUN => Translate::t('Mese (AAAA-MM)'),
        ImportLogEntity::TARIFF => Translate::t('Parametro'),
        ImportLogEntity::LOCALITY => Translate::t('Località o codice ISTAT'),
        default => Translate::t('Comune o codice ISTAT'),
    },
    'widget' => 'textFilter',
    'validationRules' => $filterRules['search'],
];
$id = (int) $data['id'];
/** @var WebView $this */
$this->setParameter('pageModals', FilterModal::render(
    id: $modalId,
    title: Translate::t('Filtri variazioni'),
    action: $baseUrl . '/view/' . $id,
    filters: [...$filters, '_return' => $backUrl],
    fields: $fields,
    variant: 'info',
));

$columns = [];
if (!$recovered) {
    $columns[] = new DataColumn(
        property: 'operation',
        header: Translate::t('Variazione'),
        content: static fn(array $row): string => $operations[(string) $row['operation']],
    );
}
if ($importType === ImportLogEntity::CATALOG) {
    $columns[] = new DataColumn(property: 'code', header: Translate::t('Codice offerta'));
    foreach (['previous_name' => Translate::t('Versione precedente'), 'name' => Translate::t('Versione importata')] as $key => $header) {
        $columns[] = new DataColumn(
            property: $key,
            header: $header,
            content: static function (array $row) use ($key, $canViewOffer, $currentUrl, $data): string {
                if ($row[$key] === null) {
                    return '–';
                }
                $name = (string) $row[$key];
                if (!$canViewOffer) {
                    return Html::encode($name);
                }
                $params = $key === 'name'
                    ? ['version' => $row['version_id'], 'edition' => $data['edition_date']]
                    : ['version' => $row['previous_id']];
                $params['_return'] = $currentUrl;
                return (string) Html::a($name, '/energy/offer/view/' . (int) $row['id'] . '?' . http_build_query($params));
            },
            encodeContent: false,
        );
    }
} elseif ($importType === ImportLogEntity::LOCALITY) {
    $columns[] = new DataColumn(property: 'code', header: Translate::t('Codice ISTAT'));
    $columns[] = new DataColumn(
        header: Translate::t('Codice comune'),
        content: static fn(array $row): string => substr((string) $row['code'], 0, 6),
        withSorting: false,
    );
    $columns[] = new DataColumn(property: 'previous_name', header: Translate::t('Prima'));
    $columns[] = new DataColumn(property: 'name', header: Translate::t('Dopo'));
} elseif ($importType === ImportLogEntity::ISTAT) {
    $columns[] = new DataColumn(property: 'code', header: Translate::t('Codice ISTAT'));
    $columns[] = new DataColumn(
        property: 'previous_name',
        header: Translate::t('Prima'),
        content: static fn(array $row): string => MunicipalityPresenter::location($row, previous: true),
    );
    $columns[] = new DataColumn(
        property: 'name',
        header: Translate::t('Dopo'),
        content: static fn(array $row): string => MunicipalityPresenter::location($row),
    );
} else {
    $pun = $importType === ImportLogEntity::PUN;
    $columns[] = new DataColumn(
        property: 'reference_date',
        header: $pun ? Translate::t('Mese') : Translate::t('Edizione'),
        content: static fn(array $row): string => $pun
            ? MarketPricePresenter::month((string) $row['reference_date'])
            : CatalogPresenter::date((string) $row['reference_date']),
    );
    if (!$pun) {
        $columns[] = new DataColumn(
            property: 'parameter_code',
            header: Translate::t('Parametro'),
            content: static fn(array $row): string => strtoupper((string) $row['parameter_code']),
        );
        $columns[] = new DataColumn(
            header: Translate::t('Unità'),
            withSorting: false,
            content: static fn(array $row): string => TariffPresenter::unit((string) $row['parameter_code']),
        );
    }
    foreach (['previous_amount' => Translate::t('Prima'), 'amount' => Translate::t('Dopo')] as $key => $header) {
        if ($recovered && $key === 'previous_amount') {
            continue;
        }
        $columns[] = new DataColumn(
            property: $key,
            header: ($recovered ? Translate::t('Valore') : $header) . ($pun ? ' (€/kWh)' : ''),
            content: static fn(array $row): string => $row[$key] === null ? '–' : MarketPricePresenter::price((string) $row[$key]),
        );
        if (!$pun) {
            $source = $key === 'previous_amount' ? 'previous_source' : 'source';
            $columns[] = new DataColumn(
                property: $source,
                header: $source === 'previous_source' ? Translate::t('Fonte precedente') : Translate::t('Fonte'),
                content: static fn(array $row): string => $row[$source] === null ? '–' : TariffPresenter::source((string) $row[$source]),
            );
        }
    }
}

$routeArguments = $type === null ? ['id' => $id] : ['type' => $type, 'id' => $id];
echo Grid::render(
    title: $recovered ? Translate::t('Dati recuperati') : match ($importType) {
        ImportLogEntity::CATALOG => Translate::t('Variazioni delle offerte'),
        ImportLogEntity::PUN => Translate::t('Mensilità PUN nuove o rettificate'),
        ImportLogEntity::TARIFF => Translate::t('Parametri nuovi o rettificati'),
        ImportLogEntity::LOCALITY => Translate::t('Variazioni delle località ISTAT'),
        default => Translate::t('Variazioni dei comuni ISTAT'),
    },
    reader: $changes,
    toolbar: FilterModal::button($modalId, FilterModal::activeCount($filters, $fields)),
    variant: 'info',
    urlCreator: static fn(array $arguments, array $query): string => (string) $gridUrlCreator($routeArguments, $query),
    queryParameters: $filters,
    pageSize: 20,
    columns: $columns,
);
